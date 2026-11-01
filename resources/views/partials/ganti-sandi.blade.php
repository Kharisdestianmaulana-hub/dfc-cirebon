{{-- Formulir ganti kata sandi. Dipakai empat panel; nama rute dikirim dari
     halaman induk supaya guard tidak pernah dipilih oleh permintaan. --}}
<div class="sandi-panel">
    <h3 class="sandi-judul"><i class="ph-fill ph-lock-key" style="color:#ff0000;"></i> Ganti Kata Sandi</h3>

    <form method="POST" action="{{ route($ruteGantiSandi) }}" class="sandi-form" autocomplete="off">
        @csrf
        <label>Kata Sandi Lama</label>
        <input type="password" name="sandi_lama" required maxlength="200" autocomplete="current-password">

        <label>Kata Sandi Baru</label>
        <input type="password" name="sandi_baru" required maxlength="200" autocomplete="new-password">
        <small class="sandi-petunjuk">Minimal 8 karakter dan mengandung huruf serta angka.</small>

        <label>Ulangi Kata Sandi Baru</label>
        <input type="password" name="sandi_ulangi" required maxlength="200" autocomplete="new-password">

        <button type="submit" class="sandi-kirim"><i class="ph-bold ph-floppy-disk"></i> Ganti Kata Sandi</button>
        <p class="sandi-catatan">Setelah diganti, semua sesi akun ini ditutup dan Anda diminta masuk kembali.</p>
    </form>

    @if ($errors->has('sandi_lama') || $errors->has('sandi_baru') || $errors->has('sandi_ulangi'))
        <div class="sandi-galat">{{ $errors->first('sandi_lama') ?: ($errors->first('sandi_baru') ?: $errors->first('sandi_ulangi')) }}</div>
    @endif
</div>

<style>
    .sandi-panel { background: #fff; border-radius: 12px; padding: 20px 22px; margin-top: 20px; box-shadow: 0 4px 14px rgba(0,0,0,.05); max-width: 520px; }
    .sandi-judul { margin: 0 0 14px; font-size: 15px; color: #333; }
    .sandi-form label { display: block; font-size: 12px; color: #667085; margin: 12px 0 5px; }
    .sandi-form input { width: 100%; padding: 10px 12px; border: 1px solid #d9dce1; border-radius: 8px; font-size: 14px; box-sizing: border-box; }
    .sandi-petunjuk { display: block; font-size: 11px; color: #98a2b3; margin-top: 5px; }
    .sandi-kirim { margin-top: 16px; width: 100%; padding: 12px; border: 0; border-radius: 8px; background: #fd020f; color: #fff; font-weight: bold; cursor: pointer; }
    .sandi-kirim:hover { background: #d10000; }
    .sandi-catatan { font-size: 12px; color: #667085; margin: 10px 0 0; }
    .sandi-galat { margin-top: 12px; background: #fdecea; color: #b71c1c; padding: 10px; border-radius: 8px; font-size: 13px; }
</style>
