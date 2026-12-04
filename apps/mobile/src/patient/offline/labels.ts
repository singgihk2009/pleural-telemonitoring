import type { LocalState } from './core';
export const stateText: { [state in LocalState]: string } = {
  DRAFT: 'Draf tersimpan aman di ponsel', PENDING_SYNC: 'Pengiriman belum dikonfirmasi',
  SYNCING: 'Menunggu konfirmasi pengiriman', SYNCED: 'Pengiriman dikonfirmasi',
  RECONCILIATION_REQUIRED: 'Isian masih tersimpan. Periksa riwayat.', REJECTED: 'Isian tidak diterima. Periksa jawaban.',
};
export const reasonText: { [reason: string]: string } = {
  RECEIPT_MISMATCH: 'Tanda terima tidak cocok. Hentikan dan hubungi tim penelitian.',
  CALENDAR_POLICY_CHANGED: 'Jadwal pengisian berubah. Isian tetap disimpan dan perlu ditinjau sebelum pengiriman baru.',
  RETENTION_REVIEW: 'Draf lama memerlukan peninjauan; tidak dikirim otomatis.',
  VERSION_DATE_OR_STATUS_CHANGED: 'Versi, tanggal, atau kelayakan berubah. Isian lama tetap disimpan.',
  CONFLICT_CHECK_HISTORY: 'Periksa riwayat sebelum melanjutkan.',
  VALIDATION_REVIEW: 'Jawaban perlu ditinjau. Isian yang sudah diantrekan tidak diubah otomatis.',
  RECONCILIATION_NO_RECEIPT: 'Pemeriksaan selesai; belum ada tanda terima yang cocok. Isian tetap tersimpan dan tidak dikirim otomatis.',
  RECONCILIATION_READ_FAILED: 'Pengiriman belum dapat diperiksa. Isian tetap tersimpan dan tidak dikirim otomatis.',
  AUTH_REQUIRED: 'Silakan masuk kembali.',
  DELIVERY_UNCERTAIN: 'Layanan belum mengonfirmasi penyimpanan. Percobaan ulang memakai isian yang sama.',
};
