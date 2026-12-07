import { matchesResearchProfile, type ResearchProfileMarker } from './api';

export type Question = {
  code: string; label: string; required: boolean;
  options: { id: number; label: string }[];
};
export type ClinicalResult = {
  level: 'HIJAU' | 'KUNING' | 'MERAH';
  rule_version: 'CLINICAL-VAS-V2';
} & ResearchProfileMarker;
export function clinicalResult(value: unknown): ClinicalResult | undefined {
  const result = value as Partial<ClinicalResult> | undefined;
  if (!result || !matchesResearchProfile(result) || result.rule_version !== 'CLINICAL-VAS-V2'
    || !result.level || !['HIJAU', 'KUNING', 'MERAH'].includes(result.level)) return undefined;
  return { ...(result.research_final === true ? { research_final: true } : { synthetic_uat: true }),
    rule_version: result.rule_version, level: result.level };
}
export type Assessment = {
  id: string; date_wib: string; study_day: number; vas_mm: number;
  calendar_policy?: 'discharge_v1' | 'procedure_v1';
  type: string; filled_by: string; received_at: string; device_created_at: string;
  clinical_result?: ClinicalResult;
  version: string | null; answers: { code: string; option_id: number; value: string; question_label?: string | null; answer_label?: string | null }[];
};
export type AssessmentStatus = {
  available: boolean; can_submit: boolean; submission_id: string; date_wib: string; study_day: number | null;
  calendar_policy?: 'discharge_v1';
  questionnaire: { version: string; questions: Question[] } | null;
  submitted: Assessment | null;
};
export type Submission = {
  submission_id: string; version: string; date_wib: string; vas_mm: number;
  calendar_policy?: 'discharge_v1'; study_day?: number;
  filled_by: 'PASIEN' | 'KELUARGA'; device_created_at: string;
  answers: { code: string; option_id: number }[];
};
export function assessmentError(error: unknown): string {
  const status = (error as { status?: number })?.status;
  if (status === 422) return 'Jawaban tidak valid. Muat ulang formulir dan periksa isian.';
  if (status === 409) return 'Versi, kalender, tanggal, atau status pengisian berubah. Muat ulang status sebelum melanjutkan.';
  if (status === 401 || status === 403) return 'Sesi berakhir atau akses dicabut. Silakan masuk kembali.';
  if (status === 429) return 'Terlalu banyak permintaan. Tunggu lalu coba lagi dengan isian yang sama.';
  return 'Hasil pengiriman belum dapat dipastikan. Periksa koneksi dan coba lagi dengan isian yang sama. Jangan membuat pengiriman baru.';
}
