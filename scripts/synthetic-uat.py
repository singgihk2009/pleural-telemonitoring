#!/usr/bin/env python3
"""Provision and optionally exercise TeleNapas via an allowlisted isolated API."""
import argparse
from datetime import datetime, time, timedelta, timezone
import json
from pathlib import Path
import re
import secrets
import stat
import time as clock
from urllib.error import HTTPError
from urllib.request import build_opener, HTTPRedirectHandler, ProxyHandler, Request
from zoneinfo import ZoneInfo


ROOT = Path(__file__).resolve().parents[1]
BASE = "http://127.0.0.1:18026/api/v1"
RELEASE_BASE = "https://telenapas.sintaraniapp.net/api/v1"
EMAIL = "synthetic-uat-researcher@example.invalid"
REFERENCE = "SYNTHETIC-UAT-TECHNICAL-ONLY"
WIB = ZoneInfo("Asia/Jakarta")
DAYS = (1, 15, 29, 30)


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, request, *args):
        return None


OPENER = build_opener(ProxyHandler({}), NoRedirect())


def ensure(condition, message):
    if not condition:
        raise RuntimeError(message)


def api(path, *, token=None, body=None, expected=200, method=None):
    headers = {"Accept": "application/json"}
    if token:
        headers["Authorization"] = f"Bearer {token}"
    if body is not None:
        headers["Content-Type"] = "application/json"
    request = Request(BASE + path, data=None if body is None else json.dumps(body).encode(),
                      headers=headers, method=method)
    try:
        with OPENER.open(request, timeout=15) as result:
            code, raw = result.status, result.read()
    except HTTPError as error:
        code, raw = error.code, b"{}"
    ensure(code in ((expected,) if isinstance(expected, int) else expected),
           f"{request.get_method()} {path} returned HTTP {code}")
    return json.loads(raw) if raw else {}


def credentials(path, generate=False):
    if generate:
        values = {"researcher_password": secrets.token_urlsafe(24)}
        pins = secrets.SystemRandom().sample(range(100000, 1000000), len(DAYS))
        values["pins"] = {str(day): str(pin) for day, pin in zip(DAYS, pins)}
        path.touch(mode=0o600, exist_ok=False)
        path.write_text(json.dumps(values, indent=2) + "\n")
        return values
    ensure(path.is_file() and not path.is_symlink() and not stat.S_IMODE(path.stat().st_mode) & 0o077,
           "Supply a private credentials file (mode 600).")
    values = json.loads(path.read_text())
    password = values.get("researcher_password", "")
    ensure(isinstance(password, str) and 16 <= len(password.encode()) <= 72, "Invalid researcher password format.")
    pins = values.get("pins", {})
    ensure(set(pins) == set(map(str, DAYS)) and len(set(pins.values())) == len(DAYS)
           and all(isinstance(pin, str) and re.fullmatch(r"[0-9]{6}", pin) for pin in pins.values()),
           "Provide one distinct 6-digit PIN per synthetic cohort day.")
    return values


def enroll(staff, code, day, pin, today):
    discharge = (today - timedelta(days=day)).isoformat()
    rows = api("/research/participants/search", token=staff, body={"search": code})["data"]
    row = next((row for row in rows if row["kode"] == code), None)
    if row is None:
        row = api("/research/participants", token=staff, expected=201, body={
            "kode": code, "kelompok": "INTERVENSI", "tanggal_pulang": discharge,
            "vas_baseline_mm": 0, "tanggal_consent": discharge, "versi_consent": "SYNTHETIC-UAT",
        })["data"]
    ensure(row["tanggal_pulang"] == discharge and row["kelompok"] == "INTERVENSI"
           and row["status"] == "AKTIF" and row["versi_consent"] == "SYNTHETIC-UAT",
           f"Synthetic participant {code} does not match expected enrollment. No changes made.")
    path = f"/participants/{row['id']}/credentials"
    state = api(path, token=staff)["data"]
    if state["status"] == "BELUM_DITERBITKAN":
        api(path, token=staff, body={"pin": pin, "expected_revision": state["revision"]}, expected=201)
    else:
        ensure(state["status"] == "AKTIF", f"Credentials for {code} require manual review.")
    login = api("/auth/patient/login", body={"code": code, "pin": pin})
    return row["id"], login["access_token"]


def enroll_control(staff, code, today):
    discharge = (today - timedelta(days=30)).isoformat()
    rows = api("/research/participants/search", token=staff, body={"search": code})["data"]
    row = next((row for row in rows if row["kode"] == code), None)
    if row is None:
        row = api("/research/participants", token=staff, expected=201, body={
            "kode": code, "kelompok": "KONTROL", "tanggal_pulang": discharge,
            "vas_baseline_mm": 0, "tanggal_consent": discharge, "versi_consent": "SYNTHETIC-UAT",
        })["data"]
    ensure(row["tanggal_pulang"] == discharge and row["kelompok"] == "KONTROL"
           and row["status"] == "AKTIF" and row["versi_consent"] == "SYNTHETIC-UAT",
           f"Synthetic control participant {code} does not match expected enrollment. No changes made.")


def publish_daily(staff, version, now):
    path = "/research/daily-instruments"
    index = api(path, token=staff)
    page = index
    for number in range(1, index["meta"]["last_page"] + 1):
        if number > 1:
            page = api(f"{path}?page={number}", token=staff)
        if any(entry["version"] == version for entry in page["data"]):
            return
    definition = json.loads((ROOT / "docs/uat/pr26/daily-assessment.release-candidate.json").read_text())["definition"]
    definition["version"] = version
    for question in definition["questions"]:
        question["code"] = "SYNTHETIC_UAT_" + question["code"]
    effective = now + timedelta(seconds=10)
    expires = datetime.combine(now.date() + timedelta(days=1), time(), WIB)
    ensure(effective < expires, "Wait for the next WIB date before publishing.")
    utc = lambda value: value.astimezone(timezone.utc).isoformat(timespec="milliseconds").replace("+00:00", "Z")
    receipt = api(path + "/publish", token=staff, expected=201, body=definition | {
        "expected_current_version": index["current_version"], "approval_reference": REFERENCE,
        "effective_at": utc(effective), "expires_at": utc(expires), "confirm_publication": True,
    })["data"]
    ensure(receipt["version"] == version and receipt["approval_reference"] == REFERENCE, "Unexpected publication receipt.")
    clock.sleep(max(0, (effective - datetime.now(WIB)).total_seconds()) + 1)


def publish_education(staff):
    source = json.loads((ROOT / "apps/api/resources/education/research-baseline.json").read_text())
    topic = next(item for item in source if item["code"] == "EDU-02")
    code = "SYN-UAT-EDU-02"
    path = f"/research/education/{code}"
    current = api(path, token=staff, expected=(200, 404)).get("data")
    if current is None:
        current = api("/research/education", token=staff, expected=201, body={
            **topic, "code": code, "title": "SYNTHETIC UAT · Referensi edukasi",
            "description": "Materi uji tampilan dan pembukaan tautan eksternal di lingkungan sintetis.",
        })["data"]
    elif current["status"] == "PUBLISHED":
        return
    else:
        ensure(current["status"] == "DRAFT" and current["title"] == "SYNTHETIC UAT · Referensi edukasi",
               "Existing education topic requires manual review.")
    api(path + "/publish", token=staff, body={
        "expected_version": current["version"], "confirm": True, "approval_reference": REFERENCE,
    })


def smoke(staff, patients, expected_version, stamp):
    daily_path = "/patient/assessments"
    for day, (participant, token) in patients.items():
        status = api(daily_path + "/status", token=token)["data"]
        ensure(status["study_day"] == day and status["calendar_policy"] == "discharge_v1", f"Wrong calendar for Day {day}.")
        instrument = status["questionnaire"]
        ensure(instrument and instrument["version"] == expected_version, "Expected synthetic instrument is not active.")
        questions = instrument["questions"]
        ensure([q["code"] for q in questions] == [f"SYNTHETIC_UAT_Q{i:02}" for i in range(1, 9)]
               and all(q["required"] is False for q in questions), "Daily catalog is incomplete.")
        ensure([o["label"] for o in questions[1]["options"]] == ["Tidak", "Ringan-sedang", "Hebat"], "Wrong Q02 options.")
        if day in (1, 15):
            if status["submitted"] is None:
                receipt = api(daily_path, token=token, expected=201, body={
                    "submission_id": status["submission_id"], "date_wib": status["date_wib"], "study_day": day,
                    "calendar_policy": status["calendar_policy"], "version": instrument["version"],
                    "vas_mm": 0 if day == 1 else 100, "filled_by": "PASIEN" if day == 1 else "KELUARGA",
                    "device_created_at": datetime.now(timezone.utc).isoformat(timespec="milliseconds").replace("+00:00", "Z"),
                    "answers": [] if day == 1 else [{"code": q["code"], "option_id": q["options"][-1]["id"]} for q in questions],
                })["data"]
            else:
                receipt = status["submitted"]
            ensure(len(receipt["answers"]) == (0 if day == 1 else 8), "Unexpected stored symptom answers.")
            retry = {key: receipt[key] for key in ("version", "date_wib", "study_day", "calendar_policy", "vas_mm", "filled_by", "device_created_at")}
            retry["device_created_at"] = datetime.fromisoformat(retry["device_created_at"]).isoformat(timespec="milliseconds").replace("+00:00", "Z")
            retry["submission_id"] = receipt["id"]
            retry["answers"] = [{key: answer[key] for key in ("code", "option_id")} for answer in receipt["answers"]]
            ensure(api(daily_path, token=token, body=retry) == {"data": receipt, "replayed": True}, "Daily receipt changed on replay.")
            ensure(any(entry["id"] == receipt["id"] for entry in api(f"/participants/{participant}/assessments", token=staff)["data"]),
                   "Research dashboard endpoint cannot retrieve the Daily Assessment.")
        final = api("/patient/health-itues/status", token=token)["data"]
        if day < 30:
            ensure(not final["can_submit"] and final["study_day"] == day, "Health-ITUES opened before Day 30.")
        else:
            if final["submitted"] is None:
                instrument = final["instrument"]
                ensure(final["can_submit"] and instrument
                       and sum(len(group["items"]) for group in instrument["subscales"]) == 20,
                       "Day 30 Health-ITUES is unavailable.")
                body = {"submission_id": final["submission_id"], "version": instrument["version"],
                        "contract_version": instrument["contract_version"], "answers": {"S01": 4}}
                receipt = api("/patient/health-itues/responses", token=token, expected=201, body=body)["data"]
            else:
                receipt = final["submitted"]
                body = {key: receipt[key] for key in ("submission_id", "version", "answers")}
                body["contract_version"] = "health_itues_response_v1"
            rows = api("/research/health-itues/responses", token=staff)["data"]
            ensure(receipt["answers"] == {"S01": 4} and
                   api("/patient/health-itues/responses", token=token, body=body) == {"data": receipt, "replayed": True},
                   "Health-ITUES raw receipt does not match.")
            ensure(any(row["participant_code"] == f"SYN-UAT-SMOKE-{stamp}-D30"
                       and row["answers"] == receipt["answers"] for row in rows),
                   "Research dashboard endpoint cannot retrieve the Health-ITUES receipt.")
    education = api("/patient/education/SYN-UAT-EDU-02", token=patients[1][1])["data"]
    ensure(any(ref["type"] == "YOUTUBE" and ref["url"].startswith("https://youtu.be/QDgrjQTLdB0")
               for ref in education["references"]), "External YouTube URL missing.")
    print("PASS: synthetic API enrollment, login, Daily Assessment receipts and replay, Health-ITUES, education and researcher reads.")


def main():
    global BASE
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--credentials", type=Path, required=True)
    parser.add_argument("--generate-credentials", action="store_true")
    parser.add_argument("--cohort", default="REPORT", help="1–8 uppercase letters/digits")
    parser.add_argument("--api-base", choices=[BASE, RELEASE_BASE], default=BASE)
    parser.add_argument("--include-control", action="store_true", help="Enroll a Day 30 control without patient credentials.")
    parser.add_argument("--publish", action="store_true")
    parser.add_argument("--confirm-publication", action="store_true")
    parser.add_argument("--smoke", action="store_true", help="Writes test responses. Use cohort SMOKE.")
    args = parser.parse_args()
    BASE = args.api_base
    try:
        ensure(re.fullmatch(r"[A-Z0-9]{1,8}", args.cohort), "Invalid cohort.")
        ensure(args.publish == args.confirm_publication, "Publication needs both explicit flags.")
        ensure(not args.smoke or args.cohort == "SMOKE", "Use --cohort SMOKE so report participants are left unused.")
        data = credentials(args.credentials, args.generate_credentials)
        if args.generate_credentials:
            return
        profile = api("/synthetic-uat/profile")
        ensure(profile == {"profile": "TELENAPAS_SYNTHETIC_UAT", "health_itues": True}, "Isolated UAT profile and Health-ITUES flag required.")
        now = datetime.now(WIB)
        stamp = now.strftime("%Y%m%d")
        version = f"SYNTHETIC-UAT-PR26-{stamp}"
        staff = api("/auth/staff/login", body={"email": EMAIL, "password": data["researcher_password"]})["access_token"]
        patients = {}
        try:
            for day in DAYS:
                code = f"SYN-UAT-{args.cohort}-{stamp}-D{day:02}"
                patients[day] = enroll(staff, code, day, data["pins"][str(day)], now.date())
                print(f"Ready: {code}")
            if args.include_control:
                control_code = f"SYN-UAT-{args.cohort}-{stamp}-C30"
                enroll_control(staff, control_code, now.date())
                print(f"Ready: {control_code} (control, no patient credentials)")
            if args.publish:
                publish_daily(staff, version, now)
                publish_education(staff)
            if args.smoke:
                smoke(staff, patients, version, stamp)
        finally:
            for token in [staff, *(token for _, token in patients.values())]:
                try:
                    api("/auth/logout", token=token, method="POST", expected=(200, 204))
                except (OSError, RuntimeError):
                    pass
    except (OSError, RuntimeError, ValueError, KeyError, TypeError) as error:
        parser.exit(1, f"Synthetic UAT failed: {error}\n")


if __name__ == "__main__":
    main()
