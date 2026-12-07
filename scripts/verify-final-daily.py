#!/usr/bin/env python3
"""Compare a content-only UAT publication export with the reviewed repository mirror."""
import argparse
import hashlib
import json
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / "docs/uat/pr26/daily-assessment.release-candidate.json"
UAT_MIRROR_SHA256 = "6efc50cdab1a16a35f42edf5c16163298daeb829f3125660cfe33b3d741752a8"


def digest(value, *, sort_keys):
    wire = json.dumps(value, ensure_ascii=False, separators=(",", ":"), sort_keys=sort_keys)
    return hashlib.sha256(wire.encode("utf-8")).hexdigest()


def main():
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("uat_export", type=Path, nargs="?", help="Allowlisted JSON with schedule and questions only")
    args = cli.parse_args()

    definition = json.loads(SOURCE.read_text(encoding="utf-8"))["definition"]
    questions = definition["questions"]
    uat_questions = [q | {"code": "SYNTHETIC_UAT_" + q["code"]} for q in questions]
    mirror_hash = digest(uat_questions, sort_keys=False)
    if mirror_hash != UAT_MIRROR_SHA256:
        raise SystemExit("Repository catalog does not reproduce the checked-in UAT mirror digest.")

    if args.uat_export:
        export = json.loads(args.uat_export.read_text(encoding="utf-8"))
        expected = {"schedule": definition["schedule"], "questions": uat_questions}
        if digest(export, sort_keys=True) != digest(expected, sort_keys=True):
            raise SystemExit("UAT publication differs from the repository mirror. Stop and reconcile the source.")
        print("UAT publication export matches the repository mirror.")
    else:
        print("Repository mirror verified. Active UAT publication export was not supplied.")

    for uat, final in zip(uat_questions, questions, strict=True):
        print(f"{uat['code']} -> {final['code']}")
    print(f"UAT question digest: {mirror_hash}")
    print("Final content digest: " + digest({"schedule": definition["schedule"], "questions": questions}, sort_keys=True))


if __name__ == "__main__":
    main()
