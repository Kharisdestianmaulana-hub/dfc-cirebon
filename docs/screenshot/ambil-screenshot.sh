#!/bin/bash
# Skrip pengambilan tangkapan layar seluruh halaman aplikasi DFC Cirebon.
# Memakai Chrome headless agar hasilnya nyata dan dapat dipakai sebagai
# bukti visual pada laporan.
#
# Jalankan dari direktori proyek: bash docs/screenshot/ambil-screenshot.sh

CHROME="/c/Program Files/Google/Chrome/Application/chrome.exe"
BASE="http://127.0.0.1:8000"
FOLDER_HASIL="$(cd "$(dirname "$0")" && pwd)"
LEBAR=1440
TINGGI=1000

# Chrome hanya menerima alamat berkas gaya sistem tempatnya berjalan, jadi
# direktori sementara dibuat lalu disesuaikan bila perlu.
SEMENTARA=$(mktemp -d)
SEMENTARA_CHROME=$(cygpath -w "$SEMENTARA" 2>/dev/null || echo "$SEMENTARA")

# Daftar: nama-berkas|alamat
#
# Halaman lacak sengaja dibawa beserta nomor HP pencariannya. Tanpa daftar
# pertanyaan, yang tertangkap hanya formulir kosong, padahal justru isi
# riwayat dan percakapan yang ingin ditunjukkan. Nomor dan kode pesanan di
# bawah berasal dari data contoh yang sudah disamarkan oleh DataAsliSeeder.
#
# Dua halaman pelacakan (07 dan 16) tidak ikut di sini: isinya baru muncul
# setelah pramuat halaman publik selesai, dan Chrome mode perintah tidak selalu
# memicu peristiwa `load`. Keduanya diambil oleh ambil-panel-login.cjs yang
# menyingkirkan preloader lewat DevTools Protocol.
DAFTAR=(
  "01-beranda|/"
  "02-menu|/menu"
  "03-lokasi|/lokasi"
  "04-profil|/profil"
  "05-kemitraan|/kemitraan"
  "06-pesanan|/pesanan"
  "08-login-gudang|/gudang/login"
  "09-login-outlet|/outlet/login"
  "10-login-mitra|/mitra/login"
  "11-login-owner|/owner/login"
)

for ITEM in "${DAFTAR[@]}"; do
  NAMA="${ITEM%%|*}"
  ALAMAT="${ITEM##*|}"
  "$CHROME" --headless=new --disable-gpu --no-sandbox --hide-scrollbars \
    --window-size=${LEBAR},${TINGGI} \
    --screenshot="${SEMENTARA_CHROME}/${NAMA}.png" \
    --virtual-time-budget=9000 \
    "${BASE}${ALAMAT}" > /dev/null 2>&1
  if [ -f "${SEMENTARA}/${NAMA}.png" ]; then
    UKURAN=$(stat -c %s "${SEMENTARA}/${NAMA}.png")
    cp "${SEMENTARA}/${NAMA}.png" "${FOLDER_HASIL}/${NAMA}.png"
    echo "OK    ${NAMA}.png (${UKURAN} bita)"
  else
    echo "GAGAL ${NAMA}.png"
  fi
done

rm -rf "$SEMENTARA"

echo ""
echo "Selesai. Berkas tersimpan di ${FOLDER_HASIL}"
