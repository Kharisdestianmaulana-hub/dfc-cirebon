<?php

namespace App\Http\Controllers;

use App\Models\AdminGudang;
use App\Models\AdminOutlet;
use App\Models\AkunMitra;
use App\Models\LaporanKeuangan;
use App\Models\LogAktivitas;
use App\Models\Lokasi;
use App\Models\Menu;
use App\Models\PengajuanMitra;
use App\Models\PengaturanToko;
use App\Models\PenjualanHarian;
use App\Models\ProfilPerusahaan;
use App\Models\RequestStok;
use App\Models\RiwayatStok;
use App\Models\StokGudang;
use App\Models\TransaksiPesanan;
use App\Services\LayananStok;
use App\Support\AturanSandi;
use App\Support\BantuanTanggal;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Controller Owner.
 * Panel kendali utama yang menggabungkan seluruh modul manajemen:
 * dashboard, kelola menu, kelola lokasi, aktivasi outlet, stok gudang,
 * permintaan stok, laporan, riwayat penjualan, log, profil, kemitraan, dan akun mitra.
 */
class OwnerController extends Controller
{
    public function __construct(
        private readonly LayananStok $layananStok,
    ) {}

    // =================================================================
    // AUTENTIKASI OWNER
    // =================================================================

    /**
     * Menampilkan halaman login owner.
     */
    public function tampilLogin(Request $request)
    {
        // Bila sudah login, langsung arahkan ke dashboard.
        if (Auth::guard('owner')->check()) {
            return redirect()->route('owner.dashboard');
        }

        return view('owner.login', [
            'judul' => 'Login Owner DFC Cirebon',
        ]);
    }

    /**
     * Memproses login owner.
     */
    public function prosesLogin(Request $request)
    {
        $masuk = $request->validate([
            'user' => ['required', 'string'],
            'pass' => ['required', 'string'],
        ]);

        // Nama kolom guard harus sama dengan kolom tabel akun_owner, dan kunci
        // sandi wajib bernama "password" karena EloquentUserProvider memakai
        // kata itu untuk memisahkan pencocokan baris dari pemeriksaan hash.
        $kredensial = [
            'username' => $masuk['user'],
            'password' => $masuk['pass'],
        ];

        if (Auth::guard('owner')->attempt($kredensial)) {
            $request->session()->regenerate();

            $akun = Auth::guard('owner')->user();
            $akun->forceFill([
                'waktu_masuk_terakhir' => now(),
                'ip_masuk_terakhir' => $request->ip(),
            ])->save();

            LogAktivitas::catat($akun->username, 'Masuk Panel Owner', 'Berhasil masuk dari '.(string) $request->ip(), 'owner');

            return redirect()->route('owner.dashboard');
        }

        // Penolakan tercatat oleh penyimak peristiwa Failed, bukan di sini,
        // supaya keempat wilayah login memakai bentuk pencatatan yang sama.
        return back()->withErrors([
            'login' => 'Username atau password owner salah.',
        ]);
    }

    /**
     * Memproses logout owner.
     */
    public function logout(Request $request)
    {
        if ($akun = Auth::guard('owner')->user()) {
            LogAktivitas::catat($akun->username, 'Keluar Panel Owner', 'Owner menutup sesi kerjanya.', 'owner');
        }

        Auth::guard('owner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('owner.login');
    }

    // =================================================================
    // DASHBOARD
    // =================================================================

    /**
     * Menampilkan dashboard owner beserta ringkasan bisnis hari ini.
     */
    public function dashboard()
    {
        $hariIni = now()->toDateString();

        // Ambil seluruh data ringkasan dalam satu kumpulan query.
        $totalOmzet = (float) LaporanKeuangan::query()->where('tanggal', $hariIni)->sum('omzet_bersih');
        $jumlahKritis = StokGudang::query()->kritis()->count();
        $totalItemTerjual = (int) PenjualanHarian::query()->where('tanggal', $hariIni)->sum('qty');
        $outletBuka = PengaturanToko::query()->where('status', 'buka')->count();
        $requestPending = RequestStok::query()->pending()->count();

        // Data chart omzet tujuh hari terakhir.
        $labelsChart = [];
        $valuesChart = [];
        for ($i = 6; $i >= 0; $i--) {
            $tanggal = now()->subDays($i);
            $labelsChart[] = BantuanTanggal::tanggalSingkat($tanggal);
            $valuesChart[] = (float) LaporanKeuangan::query()
                ->where('tanggal', $tanggal->toDateString())
                ->sum('omzet_bersih');
        }

        return view('owner.dashboard', [
            'judul' => 'Dashboard Owner - DFC Cirebon',
            'active' => 'dashboard',
            'tanggalLengkap' => BantuanTanggal::tanggalLengkap(),
            'totalOmzet' => $totalOmzet,
            'kartuOmzet' => $this->kelasKartuOmzet($totalOmzet),
            'jumlahKritis' => $jumlahKritis,
            'totalItemTerjual' => $totalItemTerjual,
            'outletBuka' => $outletBuka,
            'requestPending' => $requestPending,
            'chartLabels' => $labelsChart,
            'chartValues' => $valuesChart,
            'timeline' => $this->susunTimeline($hariIni),
            'laporanTerbaru' => LaporanKeuangan::query()->orderByDesc('id')->limit(5)->get(),
            'menuTerlaris' => PenjualanHarian::query()
                ->select('nama_menu', DB::raw('SUM(qty) as total_terjual'))
                ->where('tanggal', $hariIni)
                ->groupBy('nama_menu')
                ->orderByDesc('total_terjual')
                ->limit(5)
                ->get(),
        ]);
    }

    /**
     * Menentukan kelas warna kartu omzet berdasarkan nilainya.
     */
    private function kelasKartuOmzet(float $total): string
    {
        if ($total > 0 && $total < 200000) {
            return 'omzet-biru';
        }
        if ($total >= 200000 && $total < 500000) {
            return 'omzet-hijau';
        }
        if ($total >= 500000 && $total < 1000000) {
            return 'omzet-oranye';
        }
        if ($total >= 1000000) {
            return 'omzet-merah';
        }

        return 'omzet-putih';
    }

    /**
     * Menyusun linimasa aktivitas terkini dari penjualan, permintaan stok,
     * dan laporan keuangan hari ini.
     *
     * @return array<int, array<string, string>>
     */
    private function susunTimeline(string $hariIni): array
    {
        $timeline = [];

        // Aktivitas penjualan hari ini.
        foreach (PenjualanHarian::query()->where('tanggal', $hariIni)->orderByDesc('waktu')->limit(5)->get() as $row) {
            $timeline[] = [
                'waktu' => now()->setTimeFromTimeString((string) $row->waktu)->toDateTimeString(),
                'outlet' => ucfirst((string) $row->kode_outlet),
                'teks' => 'Menjual <b>'.e($row->nama_menu).'</b> senilai <b style="color:#2e7d32;">Rp '.number_format((float) $row->subtotal, 0, ',', '.').'</b>',
                'icon' => 'ph-fill ph-shopping-cart',
                'color' => '#2e7d32',
                'bg' => '#e8f5e9',
            ];
        }

        // Aktivitas permintaan stok hari ini.
        foreach (RequestStok::query()->orderByDesc('waktu_request')->limit(5)->get() as $row) {
            if (optional($row->waktu_request)->toDateString() !== $hariIni) {
                continue;
            }
            $timeline[] = [
                'waktu' => $row->waktu_request->toDateTimeString(),
                'outlet' => (string) $row->nama_outlet,
                'teks' => 'Meminta restock <b>'.e($row->nama_barang).'</b> ke Gudang.',
                'icon' => 'ph-fill ph-truck',
                'color' => '#1565c0',
                'bg' => '#e3f2fd',
            ];
        }

        // Aktivitas penyetoran laporan hari ini.
        foreach (LaporanKeuangan::query()->where('tanggal', $hariIni)->orderByDesc('waktu_input')->limit(5)->get() as $row) {
            $timeline[] = [
                'waktu' => now()->setTimeFromTimeString((string) ($row->waktu_input ?? '00:00:00'))->toDateTimeString(),
                'outlet' => ucfirst((string) $row->kode_outlet),
                'teks' => 'Menyetor laporan dengan Omzet Bersih: <b style="color:#e65100;">Rp '.number_format((float) $row->omzet_bersih, 0, ',', '.').'</b>',
                'icon' => 'ph-fill ph-file-text',
                'color' => '#e65100',
                'bg' => '#fff3e0',
            ];
        }

        // Urutkan dari yang terbaru, ambil enam teratas.
        usort($timeline, fn ($a, $b) => strtotime($b['waktu']) <=> strtotime($a['waktu']));

        return array_slice($timeline, 0, 6);
    }

    // =================================================================
    // MODUL KELOLA MENU
    // =================================================================

    /**
     * Menampilkan daftar menu.
     */
    public function menuIndex()
    {
        return view('owner.menu.index', [
            'judul' => 'Kelola Menu - DFC Owner',
            'active' => 'menu',
            'menu' => Menu::query()->orderByDesc('id')->get(),
        ]);
    }

    /**
     * Menampilkan form tambah atau ubah menu.
     */
    public function menuForm(?int $id = null)
    {
        $menu = $id
            ? Menu::query()->find($id)
            : new Menu(['id' => '', 'nama' => '', 'harga' => '', 'gambar' => '']);

        // Bila menu yang hendak diubah tidak ditemukan, kembali ke daftar.
        if ($id && ! $menu) {
            return redirect()->route('owner.menu.index')->with('gagal', 'Menu tidak ditemukan.');
        }

        return view('owner.menu.form', [
            'judul' => ($id ? 'Ubah' : 'Tambah').' Menu - DFC Owner',
            'active' => 'menu',
            'mode' => $id ? 'edit' : 'tambah',
            'menuItem' => $menu,
            'daftarKategori' => Menu::KATEGORI,
            'daftarPemilik' => [Menu::PEMILIK_PUSAT => 'Kantor Pusat DFC']
                + AkunMitra::query()->orderBy('nama_mitra')->pluck('nama_mitra', 'username')->all(),
        ]);
    }

    /**
     * Menyimpan menu baru atau perubahan menu.
     */
    public function menuSimpan(Request $request)
    {
        $daftarPemilik = array_merge(
            [Menu::PEMILIK_PUSAT],
            AkunMitra::query()->pluck('username')->all()
        );

        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'nama' => ['required', 'string', 'max:150'],
            'harga' => ['required', 'integer', 'min:1'],
            'kategori' => ['required', Rule::in(Menu::KATEGORI)],
            'pemilik_menu' => ['required', Rule::in($daftarPemilik)],
            'foto' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('dfc.maks_gambar_kb')],
        ], [
            'nama.required' => 'Nama menu wajib diisi dengan benar.',
            'harga.min' => 'Nama menu dan harga wajib diisi dengan benar.',
            'kategori.required' => 'Kategori menu wajib dipilih agar mudah dikelompokkan.',
            ...$this->pesanGambar('foto', 'Foto menu'),
        ]);

        $id = $data['id'] ?? null;
        $menuLama = $id ? Menu::query()->find($id) : null;

        // Gambar lama dibaca dari basis data, bukan dari kiriman formulir, supaya
        // nama berkas lain tidak dipakai untuk menghapus gambar menu yang bukan miliknya.
        $gambarFinal = (string) ($menuLama->gambar ?? '');

        // Proses unggahan gambar baru bila ada.
        if ($request->hasFile('foto')) {
            $namaBaru = $this->simpanGambarPublik($request->file('foto'), 'owner', '');

            if ($namaBaru === null) {
                return back()->withInput()->with('gagal', 'Foto menu harus berupa gambar JPG, PNG, atau WEBP yang sah.');
            }

            // Hapus gambar lama bila ada dan berbeda.
            if ($gambarFinal !== '') {
                $this->hapusGambarMenu($gambarFinal);
            }

            $gambarFinal = $namaBaru;
        }

        $isi = [
            'nama' => $data['nama'],
            'harga' => (int) $data['harga'],
            'gambar' => $gambarFinal,
            'kategori' => $data['kategori'],
            'pemilik_menu' => $data['pemilik_menu'],
        ];

        // Perbarui menu lama atau buat menu baru.
        if ($id) {
            Menu::query()->whereKey($id)->update($isi);
            $pesan = 'Menu berhasil diupdate.';
        } else {
            $menuBaru = Menu::query()->create($isi);

            // Menu baru wajib langsung punya baris stok di setiap outlet aktif,
            // kalau tidak, outlet tidak dapat menjualnya dan stok tampil kosong.
            $this->layananStok->siapkanStokUntukMenu((int) $menuBaru->id);

            $pesan = 'Menu baru berhasil ditambahkan.';
        }

        return redirect()->route('owner.menu.index')->with('sukses', $pesan);
    }

    /**
     * Menghapus menu beserta gambarnya.
     */
    public function menuHapus(int $id)
    {
        $menu = Menu::query()->find($id);

        if ($menu) {
            // Baris stok outlet ikut dihapus; tanpa menu induknya baris itu
            // hanya menjadi yatim dan ikut terhitung pada rekap stok.
            DB::transaction(function () use ($menu) {
                $this->hapusGambarMenu((string) $menu->gambar);
                $menu->stokOutlet()->delete();
                $menu->delete();
            });

            return redirect()->route('owner.menu.index')->with('sukses', 'Menu berhasil dihapus.');
        }

        return redirect()->route('owner.menu.index')->with('gagal', 'Menu tidak ditemukan.');
    }

    /**
     * Ekstensi gambar yang boleh disimpan pada folder publik.
     *
     * @var array<int, string>
     */
    private const EKSTENSI_GAMBAR = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * Pesan galat berbahasa Indonesia untuk aturan unggahan gambar.
     */
    private function pesanGambar(string $kolom, string $label): array
    {
        $maks = (int) config('dfc.maks_gambar_kb');

        return [
            $kolom.'.image' => $label.' harus berupa berkas gambar.',
            $kolom.'.mimes' => $label.' harus berformat JPG, PNG, atau WEBP.',
            $kolom.'.max' => $label.' maksimal '.$maks.' KB.',
        ];
    }

    /**
     * Memindahkan berkas unggahan ke folder gambar publik dengan nama acak.
     *
     * Ekstensi diambil dari hasil pembacaan isi berkas, bukan dari nama yang
     * dikirim pengunggah. Berkas berkedok gambar dengan akhiran lain karena itu
     * tidak akan pernah tersimpan dengan nama yang bisa dieksekusi peladen.
     * Mengembalikan null bila isi berkas bukan gambar yang diizinkan.
     */
    private function simpanGambarPublik(UploadedFile $berkas, string $folder, string $awalan): ?string
    {
        $ekstensi = strtolower((string) $berkas->guessExtension());

        if (! in_array($ekstensi, self::EKSTENSI_GAMBAR, true)) {
            return null;
        }

        $namaBaru = $awalan.bin2hex(random_bytes(8)).'.'.$ekstensi;
        $berkas->move(public_path('assets/img/'.$folder), $namaBaru);

        return $namaBaru;
    }

    /**
     * Menghapus satu berkas gambar dari folder publik berdasarkan nama berkas saja.
     */
    private function hapusGambarPublik(string $folder, string $gambar): void
    {
        $namaFile = basename($gambar);

        if ($namaFile === '') {
            return;
        }

        $path = public_path('assets/img/'.$folder.'/'.$namaFile);

        if (File::isFile($path)) {
            File::delete($path);
        }
    }

    /**
     * Menghapus berkas gambar menu dari folder publik.
     */
    private function hapusGambarMenu(string $gambar): void
    {
        $this->hapusGambarPublik('owner', $gambar);
    }

    // =================================================================
    // MODUL KELOLA LOKASI
    // =================================================================

    /**
     * Menampilkan daftar lokasi.
     */
    public function lokasiIndex()
    {
        return view('owner.lokasi.index', [
            'judul' => 'Kelola Lokasi - DFC Owner',
            'active' => 'lokasi',
            'lokasi' => Lokasi::query()->orderBy('kategori')->orderBy('nama')->get(),
        ]);
    }

    /**
     * Menampilkan form tambah atau ubah lokasi.
     */
    public function lokasiForm(?int $id = null)
    {
        $lokasi = $id
            ? Lokasi::query()->find($id)
            : new Lokasi(['id' => '', 'nama' => '', 'alamat' => '', 'kategori' => '', 'latitude' => '', 'longitude' => '']);

        if ($id && ! $lokasi) {
            return redirect()->route('owner.lokasi.index')->with('gagal', 'Lokasi tidak ditemukan.');
        }

        return view('owner.lokasi.form', [
            'judul' => ($id ? 'Ubah' : 'Tambah').' Lokasi - DFC Owner',
            'active' => 'lokasi',
            'mode' => $id ? 'edit' : 'tambah',
            'lokasiItem' => $lokasi,
        ]);
    }

    /**
     * Menyimpan lokasi baru atau perubahan lokasi.
     */
    public function lokasiSimpan(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer'],
            'nama' => ['required', 'string', 'max:150'],
            'alamat' => ['required', 'string', 'max:500'],
            'kategori' => ['required', 'in:Pusat,Outlet,Mitra,Cabang'],
            'telepon' => ['nullable', 'string', 'max:30'],
            'latitude' => ['required_without:map_query', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_without:map_query', 'nullable', 'numeric', 'between:-180,180'],
            'map_query' => ['nullable', 'string', 'max:255'],
            'qris' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('dfc.maks_gambar_kb')],
        ], [
            'nama.required' => 'Nama dan alamat lokasi wajib diisi.',
            'alamat.required' => 'Nama dan alamat lokasi wajib diisi.',
            'kategori.required' => 'Kategori lokasi wajib dipilih.',
            'latitude.required_without' => 'Isi koordinat peta, atau minimal teks pencarian peta bila titik belum diketahui.',
            'longitude.required_without' => 'Isi koordinat peta, atau minimal teks pencarian peta bila titik belum diketahui.',
            'latitude.numeric' => 'Latitude dan longitude harus berupa angka koordinat peta.',
            'longitude.numeric' => 'Latitude dan longitude harus berupa angka koordinat peta.',
            ...$this->pesanGambar('qris', 'Gambar QRIS'),
        ]);

        $id = $data['id'] ?? null;
        $lokasiLama = $id ? Lokasi::query()->find($id) : null;

        // Gambar QRIS lama dibaca dari basis data agar nama berkas kiriman
        // tidak dipakai untuk menghapus berkas milik lokasi lain.
        $qrisFinal = (string) ($lokasiLama->qris_image ?? '');

        if ($request->hasFile('qris')) {
            $namaBaru = $this->simpanGambarPublik($request->file('qris'), 'qris', 'qris_');

            if ($namaBaru === null) {
                return back()->withInput()->with('gagal', 'Gambar QRIS harus berupa file JPG, PNG, atau WEBP yang sah.');
            }

            if ($qrisFinal !== '') {
                $this->hapusGambarPublik('qris', $qrisFinal);
            }

            $qrisFinal = $namaBaru;
        }

        $payload = [
            'nama' => $data['nama'],
            'alamat' => $data['alamat'],
            'kategori' => $data['kategori'],
            'telepon' => $data['telepon'] ?? null,
            'latitude' => ($data['latitude'] ?? '') === '' ? null : $data['latitude'],
            'longitude' => ($data['longitude'] ?? '') === '' ? null : $data['longitude'],
            'map_query' => ($data['map_query'] ?? '') === '' ? null : $data['map_query'],
            'qris_image' => $qrisFinal === '' ? null : $qrisFinal,
        ];

        if ($id) {
            Lokasi::query()->whereKey($id)->update($payload);
            $pesan = 'Lokasi berhasil diupdate.';
        } else {
            Lokasi::query()->create($payload);
            $pesan = 'Lokasi baru berhasil ditambahkan.';
        }

        return redirect()->route('owner.lokasi.index')->with('sukses', $pesan);
    }

    /**
     * Menghapus lokasi.
     */
    public function lokasiHapus(int $id)
    {
        $lokasi = Lokasi::query()->find($id);

        if (! $lokasi) {
            return redirect()->route('owner.lokasi.index')->with('gagal', 'Lokasi tidak ditemukan.');
        }

        $lokasi->delete();

        return redirect()->route('owner.lokasi.index')->with('sukses', 'Lokasi berhasil dihapus.');
    }

    // =================================================================
    // MODUL AKTIVASI OUTLET DAN KARYAWAN
    // =================================================================

    /**
     * Menampilkan halaman aktivasi outlet dan pengelolaan akun karyawan.
     */
    public function outletKaryawan()
    {
        return view('owner.outlet_karyawan', [
            'judul' => 'Aktivasi Outlet dan Karyawan - DFC Owner',
            'active' => 'outlet-karyawan',
            'lokasiBelumAktif' => Lokasi::query()->belumAktif()->orderBy('nama')->get(),
            'outletAktif' => Lokasi::query()->aktif()->orderBy('nama')->get(),
            // Nomor kabar tiap akun outlet, dipakai formulir edit di bawah.
            'nomorKabar' => AdminOutlet::query()->pluck('nomor_wa', 'username')->all(),
        ]);
    }

    /**
     * Mengaktifkan outlet baru: membuat akun admin, mengisi lokasi,
     * menyiapkan pengaturan toko, dan menyiapkan stok awal tiap menu.
     */
    public function outletAktifkan(Request $request)
    {
        // Bersihkan username dari karakter selain huruf dan angka.
        $username = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $request->input('username', '')));

        $data = $request->validate([
            'id_lokasi' => ['required', 'integer', 'exists:lokasi,id'],
            'password' => ['required', ...AturanSandi::aturan()],
            'telepon' => ['required', 'string', 'max:30'],
        ], [
            'id_lokasi.required' => 'Data aktivasi outlet wajib diisi lengkap.',
            'password.required' => 'Data aktivasi outlet wajib diisi lengkap.',
            'telepon.required' => 'Data aktivasi outlet wajib diisi lengkap.',
        ] + AturanSandi::pesan());

        // Tolak bila username kosong setelah dibersihkan.
        if ($username === '') {
            return back()->with('gagal', 'Username outlet tidak valid.');
        }

        // Tolak bila username sudah dipakai akun lain.
        if (AdminOutlet::query()->where('username', $username)->exists()) {
            return back()->with('gagal', 'Username sudah terpakai.');
        }

        $lokasi = Lokasi::query()->findOrFail($data['id_lokasi']);

        // Jalankan rangkaian aktivasi dalam satu transaksi.
        DB::transaction(function () use ($lokasi, $username, $data) {
            // Buat akun admin outlet dengan password ter-hash.
            AdminOutlet::query()->create([
                'username' => $username,
                'password' => Hash::make($data['password']),
            ]);

            // Pasang akun dan telepon pada data lokasi.
            $lokasi->update([
                'telepon' => $data['telepon'],
                'username_admin' => $username,
            ]);

            // Siapkan pengaturan toko dengan status tutup bawaan.
            PengaturanToko::query()->updateOrCreate(
                ['kode_outlet' => $username],
                ['status' => 'tutup']
            );

            // Siapkan baris stok nol untuk setiap menu yang sudah ada.
            $this->layananStok->siapkanStokUntukOutlet($username);
        });

        return redirect()->route('owner.outlet_karyawan')->with('sukses', 'Outlet berhasil diaktifkan.');
    }

    /**
     * Memperbarui data telepon, nomor kabar, dan password akun outlet.
     */
    public function outletUpdate(Request $request)
    {
        $data = $request->validate([
            'id_lokasi_edit' => ['required', 'integer', 'exists:lokasi,id'],
            'telepon_edit' => ['required', 'string', 'max:30'],
            'nomor_wa_edit' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]*$/'],
            'username_lama' => ['required', 'string'],
            'password_edit' => ['nullable', ...AturanSandi::aturan()],
        ], [
            'id_lokasi_edit.required' => 'Outlet dan nomor telepon wajib diisi.',
            'telepon_edit.required' => 'Outlet dan nomor telepon wajib diisi.',
            'nomor_wa_edit.regex' => 'Nomor WhatsApp hanya boleh berisi angka, tanda plus, dan strip.',
        ] + AturanSandi::pesan('password_edit'));

        // Perbarui nomor telepon pada data lokasi sebagai satu-satunya sumber.
        Lokasi::query()->whereKey($data['id_lokasi_edit'])->update(['telepon' => $data['telepon_edit']]);

        // Nomor untuk kabar sistem disimpan pada akunnya, bukan pada lokasi:
        // yang menerima pesan adalah orangnya, bukan gerainya.
        $nomorWa = trim((string) ($data['nomor_wa_edit'] ?? ''));

        AdminOutlet::query()
            ->where('username', $data['username_lama'])
            ->update(['nomor_wa' => $nomorWa === '' ? null : $nomorWa]);

        // Perbarui password bila diisi.
        if (! empty($data['password_edit'])) {
            AdminOutlet::query()
                ->where('username', $data['username_lama'])
                ->update(['password' => Hash::make($data['password_edit'])]);

            return redirect()->route('owner.outlet_karyawan')->with('sukses', 'Data outlet dan password berhasil diupdate.');
        }

        return redirect()->route('owner.outlet_karyawan')->with('sukses', 'Nomor telepon dan nomor kabar outlet berhasil diupdate.');
    }

    // =================================================================
    // MODUL STOK GUDANG PUSAT
    // =================================================================

    /**
     * Menampilkan halaman master stok gudang dan riwayatnya.
     */
    public function stokGudang()
    {
        $daftarBarang = StokGudang::query()->with('mitra')->orderBy('stok')->orderBy('nama_barang')->get();

        return view('owner.stok_gudang', [
            'judul' => 'Stok Gudang Pusat - DFC Owner',
            'active' => 'stok-gudang',
            'stok' => $daftarBarang,
            'kategoriTerpakai' => $daftarBarang->pluck('kategori')->filter()->unique()->values(),
            'daftarMitra' => AkunMitra::query()->orderBy('nama_mitra')->get(),
            'riwayat' => RiwayatStok::query()->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    /**
     * Menambahkan barang gudang baru.
     */
    public function stokGudangTambah(Request $request)
    {
        $data = $request->validate($this->aturanBarangGudang(), $this->pesanBarangGudang());
        $milik = $this->isiBarangGudang($data);

        DB::transaction(function () use ($data, $milik) {
            StokGudang::query()->create([
                'nama_barang' => $data['nama_barang'],
                'stok' => (int) $data['stok'],
                'satuan' => $data['satuan'],
            ] + $milik);

            // Catat penambahan ke riwayat stok.
            RiwayatStok::query()->create([
                'mitra_username' => $milik['mitra_username'] ?? null,
                'nama_barang' => $data['nama_barang'],
                'stok_lama' => 0,
                'stok_baru' => (int) $data['stok'],
                'selisih' => (int) $data['stok'],
                'admin' => 'Owner (Baru)',
            ]);
        });

        return redirect()->route('owner.stok_gudang')->with('sukses', 'Barang gudang berhasil ditambahkan.');
    }

    /**
     * Memperbarui data barang gudang.
     */
    public function stokGudangEdit(Request $request)
    {
        $data = $request->validate(
            $this->aturanBarangGudang() + ['id_barang' => ['required', 'integer', 'exists:stok_gudang,id']],
            $this->pesanBarangGudang()
        );

        $barang = StokGudang::query()->findOrFail($data['id_barang']);
        $stokLama = (int) $barang->stok;
        $stokBaru = (int) $data['stok'];
        $selisih = $stokBaru - $stokLama;
        $milik = $this->isiBarangGudang($data);
        $mitraLama = $this->teksTersimpan($barang->mitra_username);
        $mitraBaru = $milik['mitra_username'] ?? $mitraLama;

        DB::transaction(function () use ($barang, $data, $stokLama, $stokBaru, $selisih, $milik, $mitraBaru, $mitraLama) {
            $barang->update([
                'nama_barang' => $data['nama_barang'],
                'stok' => $stokBaru,
                'satuan' => $data['satuan'],
            ] + $milik);

            // Pemindahan kepemilikan barang mengubah hak lihat mitra, jadi wajib jejak.
            if ($mitraLama !== $mitraBaru) {
                LogAktivitas::catat(
                    $this->kodeOwner(),
                    'Ubah Pemilik Barang Gudang',
                    $data['nama_barang'].' kini '
                        .($mitraBaru === null ? 'menjadi barang gudang pusat' : 'menjadi titipan mitra '.$mitraBaru)
                );
            }

            // Catat ke riwayat hanya bila jumlah stok berubah.
            if ($selisih !== 0) {
                RiwayatStok::query()->create([
                    'mitra_username' => $mitraBaru,
                    'nama_barang' => $data['nama_barang'],
                    'stok_lama' => $stokLama,
                    'stok_baru' => $stokBaru,
                    'selisih' => $selisih,
                    'admin' => 'Owner (Edit)',
                ]);
            }
        });

        return redirect()->route('owner.stok_gudang')->with('sukses', 'Stok gudang berhasil diupdate.');
    }

    /**
     * Aturan validasi bersama untuk menambah dan mengubah barang gudang.
     *
     * @return array<string, array<int, string>>
     */
    private function aturanBarangGudang(): array
    {
        return [
            'nama_barang' => ['required', 'string', 'max:150'],
            'stok' => ['required', 'integer', 'min:0'],
            'satuan' => ['required', 'string', 'max:30'],
            'kategori' => ['nullable', 'string', 'max:50'],
            'mitra' => ['nullable', 'string', Rule::exists('akun_mitra', 'username')],
        ];
    }

    /**
     * Pesan galat berbahasa Indonesia untuk formulir barang gudang.
     *
     * @return array<string, string>
     */
    private function pesanBarangGudang(): array
    {
        return [
            'mitra.exists' => 'Pemilik barang harus berupa akun mitra yang benar-benar terdaftar.',
            'satuan.required' => 'Satuan wajib diisi supaya jumlah stok tidak ambigu.',
        ];
    }

    /**
     * Rangkum teks isian: hilangkan spasi lebih dan jadikan kosong menjadi null.
     */
    private function teksTersimpan(?string $teks): ?string
    {
        $teks = trim((string) $teks);

        return $teks === '' ? null : $teks;
    }

    /**
     * Kolom kategori dan pemilik yang siap dituliskan ke basis data.
     *
     * Kolom yang tidak ikut terkirim sengaja tidak dimasukkan, supaya nilai
     * lama tidak terhapus hanya karena formulir mengirim sebagian data.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function isiBarangGudang(array $data): array
    {
        $isi = [];

        if (array_key_exists('kategori', $data)) {
            $isi['kategori'] = $this->teksTersimpan($data['kategori']);
        }

        if (array_key_exists('mitra', $data)) {
            $isi['mitra_username'] = $this->teksTersimpan($data['mitra']);
        }

        return $isi;
    }

    /**
     * Menghapus barang gudang.
     */
    public function stokGudangHapus(int $id)
    {
        $barang = StokGudang::query()->find($id);

        if ($barang) {
            DB::transaction(function () use ($barang) {
                $barang->delete();

                RiwayatStok::query()->create([
                    'mitra_username' => $barang->mitra_username,
                    'nama_barang' => $barang->nama_barang,
                    'stok_lama' => 0,
                    'stok_baru' => 0,
                    'selisih' => 0,
                    'admin' => 'Owner (Hapus)',
                ]);
            });
        }

        return redirect()->route('owner.stok_gudang')->with('sukses', 'Barang gudang berhasil dihapus.');
    }

    // =================================================================
    // MODUL PERMINTAAN STOK
    // =================================================================

    /**
     * Menampilkan daftar permintaan stok dari outlet.
     */
    public function requestStok()
    {
        return view('owner.request_stok', [
            'judul' => 'Permintaan Stok Outlet - DFC Owner',
            'active' => 'request-stok',
            'requests' => RequestStok::query()->with('barangGudang')->orderByDesc('id')->get(),
        ]);
    }

    /**
     * Menyetujui permintaan stok sekaligus mengirim barangnya dari gudang.
     *
     * Persetujuan tidak boleh hanya mengubah tulisan pada tabel. Stok gudang
     * harus benar-benar berkurang dan perubahannya tercatat pada riwayat, di
     * dalam satu transaksi dengan baris gudang yang dikunci agar dua owner
     * tidak dapat mengirim barang yang sama dua kali.
     */
    public function requestStokApprove(Request $request)
    {
        $data = $request->validate([
            'id_request' => ['required', 'integer', 'exists:request_stok,id'],
        ]);

        $permintaan = RequestStok::query()->findOrFail($data['id_request']);

        if (! $permintaan->masih_menunggu) {
            return back()->with('gagal', 'Permintaan ini sudah berstatus '.$permintaan->status.' dan tidak dapat diproses ulang.');
        }

        [$berhasil, $pesan] = DB::transaction(fn () => $this->kirimBarangGudang($permintaan));

        if (! $berhasil) {
            return back()->with('gagal', $pesan);
        }

        LogAktivitas::catat(
            $this->kodeOwner(),
            'Setujui Request Stok',
            'Permintaan #'.$permintaan->id.' untuk '.$permintaan->nama_barang.' disetujui dan dikirim ke '.$permintaan->nama_outlet
        );

        return redirect()->route('owner.request_stok')->with('sukses', $pesan);
    }

    /**
     * Memindahkan satu permintaan stok dari gudang ke outlet.
     * Mengembalikan pasangan status keberhasilan dan pesan untuk owner.
     */
    private function kirimBarangGudang(RequestStok $permintaan): array
    {
        $barang = $this->telusuriBarangGudang($permintaan);

        if (! $barang) {
            return [false, 'Barang "'.$permintaan->nama_barang.'" tidak terdaftar tunggal pada master stok gudang. Perbaiki namanya lebih dulu agar pengiriman tercatat jelas.'];
        }

        $satuanPermintaan = trim((string) $permintaan->satuan);
        $satuanBarang = trim((string) $barang->satuan);

        if ($satuanPermintaan !== '' && $satuanBarang !== '' && $satuanPermintaan !== $satuanBarang) {
            return [false, 'Satuan permintaan ('.$satuanPermintaan.') berbeda dengan satuan master barang ('.$satuanBarang.'), sehingga jumlahnya tidak bisa langsung dikurangkan.'];
        }

        $jumlahDiminta = (int) $permintaan->jumlah;

        if ((int) $barang->stok < $jumlahDiminta) {
            return [false, 'Stok '.$barang->nama_barang.' di gudang tinggal '.$barang->stok.' '.$barang->satuan.', tidak cukup untuk mengirim '.$jumlahDiminta.'.'];
        }

        $stokLama = (int) $barang->stok;
        $stokBaru = $stokLama - $jumlahDiminta;

        $barang->stok = $stokBaru;
        $barang->save();

        $permintaan->stok_gudang_id = $barang->id;
        $permintaan->nama_barang = $barang->nama_barang;
        $permintaan->satuan = $barang->satuan;
        $permintaan->status = RequestStok::STATUS_DISETUJUI;
        $permintaan->alasan_tolak = '-';
        $permintaan->save();

        RiwayatStok::query()->create([
            'mitra_username' => $barang->mitra_username,
            'nama_barang' => $barang->nama_barang,
            'stok_lama' => $stokLama,
            'stok_baru' => $stokBaru,
            'selisih' => -$jumlahDiminta,
            'admin' => 'Owner (Kirim ke '.($permintaan->kode_outlet ?: $permintaan->nama_outlet).')',
        ]);

        return [true, 'Permintaan disetujui. Stok gudang '.$barang->nama_barang.' berkurang '.$jumlahDiminta.' '.$barang->satuan.' menjadi '.$stokBaru.'.'];
    }

    /**
     * Menemukan baris master gudang yang dimaksud sebuah permintaan.
     * Tautan eksplisit dipakai lebih dulu; nama hanya diterima bila hasilnya satu baris.
     */
    private function telusuriBarangGudang(RequestStok $permintaan): ?StokGudang
    {
        if ($permintaan->stok_gudang_id) {
            return StokGudang::query()->whereKey($permintaan->stok_gudang_id)->lockForUpdate()->first();
        }

        $cocok = StokGudang::query()->where('nama_barang', $permintaan->nama_barang)->lockForUpdate()->get();

        return $cocok->count() === 1 ? $cocok->first() : null;
    }

    /**
     * Menolak permintaan stok beserta alasannya.
     */
    public function requestStokTolak(Request $request)
    {
        $data = $request->validate([
            'id_request' => ['required', 'integer', 'exists:request_stok,id'],
            'alasan' => ['nullable', 'string', 'max:255'],
        ]);

        $permintaan = RequestStok::query()->findOrFail($data['id_request']);

        if (! $permintaan->masih_menunggu) {
            return back()->with('gagal', 'Permintaan ini sudah berstatus '.$permintaan->status.' dan tidak dapat diproses ulang.');
        }

        $alasan = trim((string) ($data['alasan'] ?? ''));

        $permintaan->status = RequestStok::STATUS_DITOLAK;
        $permintaan->alasan_tolak = $alasan === '' ? '-' : $alasan;
        $permintaan->save();

        LogAktivitas::catat(
            $this->kodeOwner(),
            'Tolak Request Stok',
            'Permintaan #'.$permintaan->id.' untuk '.$permintaan->nama_barang.' ditolak. Alasan: '.$permintaan->alasan_tolak
        );

        return redirect()->route('owner.request_stok')->with('sukses', 'Permintaan stok ditolak.');
    }

    // =================================================================
    // MODUL PENGATURAN AKUN GUDANG
    // =================================================================

    /**
     * Menampilkan halaman pengaturan akun admin gudang.
     */
    public function aturGudang()
    {
        return view('owner.atur_gudang', [
            'judul' => 'Atur Password Gudang - DFC Owner',
            'active' => 'atur-gudang',
            'gudang' => AdminGudang::query()->first(),
        ]);
    }

    /**
     * Menyimpan perubahan akun admin gudang.
     */
    public function aturGudangSimpan(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', ...AturanSandi::aturan()],
        ], AturanSandi::pesan());

        // Perbarui akun gudang pertama, buat bila belum ada.
        $gudang = AdminGudang::query()->first();
        if ($gudang) {
            $gudang->update([
                'username' => $data['username'],
                'password' => Hash::make($data['password']),
            ]);
        } else {
            AdminGudang::query()->create([
                'username' => $data['username'],
                'password' => Hash::make($data['password']),
            ]);
        }

        return redirect()->route('owner.atur_gudang')->with('sukses', 'Akun admin gudang berhasil diupdate.');
    }

    // =================================================================
    // MODUL LAPORAN DAN RIWAYAT
    // =================================================================

    /**
     * Menampilkan laporan keuangan per bulan dan tahun.
     */
    public function laporanFull(Request $request)
    {
        $bulan = (int) $request->input('bulan', now()->format('m'));
        $tahun = (int) $request->input('tahun', now()->format('Y'));

        return view('owner.laporan', [
            'judul' => 'Laporan Keuangan - DFC Owner',
            'active' => 'laporan-full',
            'bulan' => $bulan,
            'tahun' => $tahun,
            'laporan' => LaporanKeuangan::query()
                ->periode($bulan, $tahun)
                ->orderByDesc('tanggal')
                ->get(),
            'listBulan' => BantuanTanggal::BULAN,
        ]);
    }

    /**
     * Menampilkan riwayat penjualan web dengan penyaringan tanggal dan outlet,
     * dilengkapi ringkasan, grafik harian, peta jam sibuk, dan unduhan CSV.
     */
    public function riwayatPenjualan(Request $request)
    {
        [$mulai, $akhir] = $this->rentangRiwayat($request);
        $outlet = (string) $request->input('outlet', 'semua');
        $pesanan = $this->saringRiwayat($mulai, $akhir, $outlet);

        if ($request->query('unduh') === 'csv') {
            return $this->unduhRiwayatCsv($request, $pesanan->get(), $mulai, $akhir);
        }

        $halaman = $pesanan->orderByRaw('waktu_pesan desc, id desc')->paginate(20)->withQueryString();

        return view('owner.riwayat_penjualan', [
            'judul' => 'Riwayat Penjualan Web - DFC Owner',
            'active' => 'riwayat-penjualan',
            'tglMulai' => $mulai,
            'tglAkhir' => $akhir,
            'filterOutlet' => $outlet,
            'rentangAktif' => (string) $request->input('rentang', ''),
            'orders' => $halaman,
            'outlets' => Lokasi::query()->aktif()->orderBy('nama')->get(),
            'ringkas' => $this->ringkasRiwayat($mulai, $akhir, $outlet),
            'perHari' => $this->riwayatPerHari($mulai, $akhir, $outlet),
            'perJam' => $this->riwayatPerJam($mulai, $akhir, $outlet),
        ]);
    }

    /**
     * Tentukan batas tanggal dari preset rentang atau dari isian pengunjung.
     *
     * Preset dipakai supaya pemilik tidak perlu mengetik tanggal untuk
     * pertanyaan sehari-hari. Nilai tanggal tetap divalidasi karena kolom
     * tanggal tidak boleh diisi sembarang teks.
     *
     * @return array{0: string, 1: string}
     */
    private function rentangRiwayat(Request $request): array
    {
        $hariIni = now();

        $preset = match ((string) $request->input('rentang', '')) {
            'hari' => [$hariIni->copy(), $hariIni->copy()],
            'minggu' => [$hariIni->copy()->subDays(6), $hariIni->copy()],
            'bulan' => [$hariIni->copy()->startOfMonth(), $hariIni->copy()],
            default => null,
        };

        if ($preset !== null) {
            return [$preset[0]->toDateString(), $preset[1]->toDateString()];
        }

        $terima = $request->validate([
            'tgl_mulai' => ['nullable', 'date'],
            'tgl_akhir' => ['nullable', 'date'],
        ], [
            'tgl_mulai.date' => 'Tanggal mulai harus berbentuk tanggal, contoh 2026-11-01.',
            'tgl_akhir.date' => 'Tanggal akhir harus berbentuk tanggal, contoh 2026-11-01.',
        ]);

        $mulai = $terima['tgl_mulai'] ?? $hariIni->toDateString();
        $akhir = $terima['tgl_akhir'] ?? $hariIni->toDateString();

        // Rentang terbalik tidak menghasilkan data, jadi dibalik diam-diam
        // supaya pemilik tetap melihat angka yang dimaksud.
        if ($mulai > $akhir) {
            [$mulai, $akhir] = [$akhir, $mulai];
        }

        return [$mulai, $akhir];
    }

    /**
     * Query dasar riwayat yang dipakai bersama oleh halaman dan unduhan.
     */
    private function saringRiwayat(string $mulai, string $akhir, string $outlet)
    {
        $query = TransaksiPesanan::query()
            ->whereBetween('waktu_pesan', [$mulai.' 00:00:00', $akhir.' 23:59:59']);

        if ($outlet !== 'semua') {
            $query->where('kode_outlet', $outlet);
        }

        return $query;
    }

    /**
     * Angka ringkas periode: jumlah, nilai uang, rata-rata, dan komposisi status.
     *
     * @return array<string, mixed>
     */
    private function ringkasRiwayat(string $mulai, string $akhir, string $outlet): array
    {
        $dasar = $this->saringRiwayat($mulai, $akhir, $outlet);

        $angka = (clone $dasar)
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(total_bayar),0) as nilai, COALESCE(AVG(total_bayar),0) as rata')
            ->first();

        $status = (clone $dasar)
            ->selectRaw('status_pesanan, COUNT(*) as jumlah, COALESCE(SUM(total_bayar),0) as nilai')
            ->groupBy('status_pesanan')
            ->orderByDesc('jumlah')
            ->get();

        $perOutlet = (clone $dasar)
            ->selectRaw('kode_outlet, COUNT(*) as jumlah, COALESCE(SUM(total_bayar),0) as nilai')
            ->groupBy('kode_outlet')
            ->orderByDesc('nilai')
            ->get();

        return [
            'jumlah' => (int) ($angka->jumlah ?? 0),
            'nilai' => (float) ($angka->nilai ?? 0),
            'rata' => (float) ($angka->rata ?? 0),
            'selesai' => (int) $status->where('status_pesanan', 'Selesai')->sum('jumlah'),
            'berjalan' => (int) $status->where('status_pesanan', '!=', 'Selesai')->sum('jumlah'),
            'status' => $status,
            'outlet' => $perOutlet,
        ];
    }

    /**
     * Deret nilai penjualan per hari, lengkap dengan hari kosong bernilai nol.
     *
     * Hari tanpa pesanan tetap ikut supaya batang grafik tidak melompat dan
     * pemilik bisa melihat hari benar-benar sepi, bukan sekadar tidak ada data.
     *
     * @return array<int, array<string, mixed>>
     */
    private function riwayatPerHari(string $mulai, string $akhir, string $outlet): array
    {
        $mentah = $this->saringRiwayat($mulai, $akhir, $outlet)
            ->selectRaw('DATE(waktu_pesan) as hari, COUNT(*) as jumlah, COALESCE(SUM(total_bayar),0) as nilai')
            ->groupBy('hari')
            ->pluck('nilai', 'hari')
            ->all();

        $jumlahPerHari = $this->saringRiwayat($mulai, $akhir, $outlet)
            ->selectRaw('DATE(waktu_pesan) as hari, COUNT(*) as jumlah')
            ->groupBy('hari')
            ->pluck('jumlah', 'hari')
            ->all();

        $deret = [];
        $penanggal = Carbon::parse($mulai);
        $batas = Carbon::parse($akhir);

        // Batasi 90 hari supaya halaman tidak memuat ribuan batang kosong
        // bila pemilik sengaja memilih rentang yang sangat lebar.
        $maksimal = 90;

        while ($penanggal->lessThanOrEqualTo($batas) && count($deret) < $maksimal) {
            $hari = $penanggal->toDateString();

            $deret[] = [
                'hari' => $hari,
                'label' => $penanggal->translatedFormat('d/m'),
                'jumlah' => (int) ($jumlahPerHari[$hari] ?? 0),
                'nilai' => (float) ($mentah[$hari] ?? 0),
            ];

            $penanggal->addDay();
        }

        return $deret;
    }

    /**
     * Sebaran pesanan per jam, dipakai untuk peta jam sibuk.
     *
     * @return array<int, int>
     */
    private function riwayatPerJam(string $mulai, string $akhir, string $outlet): array
    {
        $terisi = $this->saringRiwayat($mulai, $akhir, $outlet)
            ->selectRaw('HOUR(waktu_pesan) as jam, COUNT(*) as jumlah')
            ->groupBy('jam')
            ->pluck('jumlah', 'jam')
            ->all();

        $peta = [];

        for ($jam = 0; $jam < 24; $jam++) {
            $peta[$jam] = (int) ($terisi[$jam] ?? 0);
        }

        return $peta;
    }

    /**
     * Kirim riwayat periode aktif sebagai berkas CSV.
     *
     * Setiap sel teks diberi penanda awal bila dimulai dengan karakter yang
     * bisa dibaca Excel atau LibreOffice sebagai rumus. Tanpa langkah ini,
     * satu nama pemesan berisi "=cmd|..." mampu menjalankan perintah begitu
     * pemilik membuka hasil unduhan.
     */
    private function unduhRiwayatCsv(Request $request, $orders, string $mulai, string $akhir)
    {
        $baris = [['Waktu', 'Order ID', 'Pemesan', 'Nomor HP', 'Outlet', 'Status', 'Metode Bayar', 'Item', 'Nilai (Rp)']];

        foreach ($orders as $order) {
            $item = collect($order->items)
                ->map(fn (array $r): string => ($r['qty'] ?? 1).'x '.($r['nama'] ?? '-'))
                ->implode('; ');

            $baris[] = [
                $this->selCsv((string) $order->waktu_pesan),
                $this->selCsv((string) $order->order_id),
                $this->selCsv((string) $order->nama_pemesan),
                $this->selCsv((string) $order->no_hp),
                $this->selCsv((string) $order->kode_outlet),
                $this->selCsv((string) $order->status_pesanan),
                $this->selCsv((string) $order->metode_bayar),
                $this->selCsv($item),
                number_format((float) $order->total_bayar, 0, '.', ''),
            ];
        }

        $isi = chr(239).chr(187).chr(191).implode("\r\n", array_map(
            fn (array $sel): string => implode(',', $sel),
            $baris
        ))."\r\n";

        LogAktivitas::catat(
            'owner:'.(string) Auth::guard('owner')->user()?->username,
            'Mengunduh CSV Riwayat Penjualan',
            'Periode '.$mulai.' sampai '.$akhir.', outlet '.$request->input('outlet', 'semua').', '.$orders->count().' pesanan',
            'owner'
        );

        $namaBerkas = 'dfc-riwayat-'.$mulai.'-'.$akhir.'.csv';

        return response($isi, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$namaBerkas.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * Bersihkan satu sel CSV dari kemungkinan menjadi rumus.
     */
    private function selCsv(string $nilai): string
    {
        $rapikan = str_replace(["\r", "\n"], ' ', $nilai);

        if ($rapikan !== '' && str_contains("=+-@\t", $rapikan[0])) {
            $rapikan = "'".$rapikan;
        }

        return '"'.str_replace('"', '""', $rapikan).'"';
    }

    /**
     * Menampilkan log aktivitas karyawan.
     */
    public function logAktivitas()
    {
        return view('owner.log_aktivitas', [
            'judul' => 'Log Aktivitas Karyawan - DFC Owner',
            'active' => 'log-aktivitas',
            'logs' => LogAktivitas::query()->orderByDesc('waktu')->limit(100)->get(),
        ]);
    }

    // =================================================================
    // MODUL PROFIL PERUSAHAAN
    // =================================================================

    /**
     * Menampilkan halaman pengaturan profil perusahaan.
     */
    public function profil()
    {
        return view('owner.profil', [
            'judul' => 'Atur Profil Perusahaan - DFC Owner',
            'active' => 'profil',
            'profil' => ProfilPerusahaan::ambil(),
        ]);
    }

    /**
     * Menyimpan perubahan profil perusahaan.
     */
    public function profilSimpan(Request $request)
    {
        $data = $request->validate([
            'sejarah' => ['required', 'string'],
            'visi' => ['required', 'string'],
            'misi' => ['required', 'string'],
        ]);

        ProfilPerusahaan::query()->updateOrCreate(
            ['id' => 1],
            [
                'sejarah' => $data['sejarah'],
                'visi' => $data['visi'],
                'misi' => $data['misi'],
            ]
        );

        return redirect()->route('owner.profil')->with('sukses', 'Profil perusahaan berhasil diperbarui.');
    }

    // =================================================================
    // MODUL DATA KEMITRAAN
    // =================================================================

    /**
     * Menampilkan daftar pengajuan kemitraan beserta rekap per status.
     */
    public function kemitraan(Request $request)
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', PengajuanMitra::STATUS)],
        ]);
        $statusTerpilih = $data['status'] ?? null;

        $pengajuan = PengajuanMitra::query()
            ->when($statusTerpilih, fn ($query) => $query->where('status', $statusTerpilih))
            ->orderByDesc('id')
            ->get();

        return view('owner.kemitraan', [
            'judul' => 'Data Kemitraan - DFC Owner',
            'active' => 'kemitraan',
            'pengajuan' => $pengajuan,
            'statusTerpilih' => $statusTerpilih,
            'rekap' => [
                PengajuanMitra::STATUS_MENUNGGU => PengajuanMitra::query()->where('status', PengajuanMitra::STATUS_MENUNGGU)->count(),
                PengajuanMitra::STATUS_DISETUJUI => PengajuanMitra::query()->where('status', PengajuanMitra::STATUS_DISETUJUI)->count(),
                PengajuanMitra::STATUS_DITOLAK => PengajuanMitra::query()->where('status', PengajuanMitra::STATUS_DITOLAK)->count(),
            ],
        ]);
    }

    /**
     * Menyetujui pengajuan dan membuka akses portal mitra.
     *
     * Persetujuan adalah keputusan bisnis yang tidak dapat diulang, jadi status
     * diperiksa dua kali: saat ditampilkan dan saat diproses. Pembuatan akun
     * mitra serta perubahan status dikemas dalam satu transaksi agar tidak ada
     * akun yatim bila salah satu langkah gagal.
     */
    public function kemitraanSetujui(int $id)
    {
        $pengajuan = PengajuanMitra::query()->findOrFail($id);

        if (! $pengajuan->masih_diproses) {
            return back()->with('gagal', 'Pengajuan ini sudah berstatus '.$pengajuan->status.' dan tidak dapat diproses ulang.');
        }

        $username = $this->buatUsernameMitra($pengajuan->nama);
        $kataSandi = AturanSandi::acak();

        DB::transaction(function () use ($pengajuan, $username, $kataSandi) {
            AkunMitra::query()->create([
                'nama_mitra' => $pengajuan->nama,
                'username' => $username,
                'password' => Hash::make($kataSandi),
            ]);

            $pengajuan->status = PengajuanMitra::STATUS_DISETUJUI;
            $pengajuan->waktu_diproses = now();
            $pengajuan->proses_oleh = $this->kodeOwner();
            $pengajuan->alasan_tolak = null;
            $pengajuan->save();
        });

        LogAktivitas::catat(
            $this->kodeOwner(),
            'Setujui Kemitraan',
            'Pengajuan #'.$pengajuan->id.' atas nama '.$pengajuan->nama.' disetujui, akun mitra '.$username.' dibuat.'
        );

        // Kata sandi hanya dikirim sekali sebagai flash session, tidak pernah disimpan apa adanya.
        return redirect()->route('owner.kemitraan')
            ->with('sukses', 'Pengajuan disetujui dan akun mitra siap dipakai.')
            ->with('kredensial', [
                'nama' => $pengajuan->nama,
                'username' => $username,
                'kata_sandi' => $kataSandi,
            ]);
    }

    /**
     * Menolak pengajuan kemitraan dengan alasan yang wajib diisi.
     */
    public function kemitraanTolak(Request $request, int $id)
    {
        $pengajuan = PengajuanMitra::query()->findOrFail($id);

        if (! $pengajuan->masih_diproses) {
            return back()->with('gagal', 'Pengajuan ini sudah berstatus '.$pengajuan->status.' dan tidak dapat diproses ulang.');
        }

        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:255'],
        ], [
            'alasan.required' => 'Alasan penolakan wajib diisi sebagai jejak keputusan.',
        ]);

        $pengajuan->status = PengajuanMitra::STATUS_DITOLAK;
        $pengajuan->waktu_diproses = now();
        $pengajuan->proses_oleh = $this->kodeOwner();
        $pengajuan->alasan_tolak = $data['alasan'];
        $pengajuan->save();

        LogAktivitas::catat(
            $this->kodeOwner(),
            'Tolak Kemitraan',
            'Pengajuan #'.$pengajuan->id.' atas nama '.$pengajuan->nama.' ditolak. Alasan: '.$data['alasan']
        );

        return redirect()->route('owner.kemitraan')->with('sukses', 'Pengajuan ditolak beserta alasannya.');
    }

    /**
     * Menghapus data pengajuan kemitraan.
     */
    public function kemitraanHapus(int $id)
    {
        $pengajuan = PengajuanMitra::query()->findOrFail($id);
        $pengajuan->delete();

        LogAktivitas::catat(
            $this->kodeOwner(),
            'Hapus Pengajuan Mitra',
            'Pengajuan #'.$id.' atas nama '.$pengajuan->nama.' dengan status '.$pengajuan->status.' dihapus permanen.'
        );

        return redirect()->route('owner.kemitraan')->with('sukses', 'Data pengajuan mitra berhasil dihapus.');
    }

    /**
     * Identitas owner yang sedang login, dipakai sebagai pelaku jejak audit.
     */
    private function kodeOwner(): string
    {
        return (string) (Auth::guard('owner')->user()?->username ?? '');
    }

    /**
     * Menurunkan nama calon mitra menjadi username akun yang belum dipakai.
     */
    private function buatUsernameMitra(string $nama): string
    {
        $dasar = Str::of($nama)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '-')->trim('-')->value();
        $dasar = $dasar === '' ? 'mitra' : $dasar;
        $username = trim(Str::limit($dasar, 60, ''), '-');

        $penomoran = 2;
        while (AkunMitra::query()->where('username', $username)->exists()) {
            $username = trim(Str::limit($dasar, 55, ''), '-').'-'.$penomoran++;
        }

        return $username;
    }

    // =================================================================
    // MODUL AKUN MITRA
    // =================================================================

    /**
     * Menampilkan daftar akun mitra.
     */
    public function akunMitra()
    {
        return view('owner.akun_mitra', [
            'judul' => 'Akun Kemitraan - DFC Owner',
            'active' => 'akun-mitra',
            'akun' => AkunMitra::query()->orderByDesc('id')->get(),
        ]);
    }

    /**
     * Membuat akun mitra baru.
     */
    public function akunMitraTambah(Request $request)
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', ...AturanSandi::aturan()],
        ], AturanSandi::pesan());

        // Tolak bila username sudah dipakai.
        if (AkunMitra::query()->where('username', $data['username'])->exists()) {
            return back()->with('gagal', 'Username mitra sudah dipakai.');
        }

        AkunMitra::query()->create([
            'nama_mitra' => $data['nama'],
            'username' => $data['username'],
            'password' => Hash::make($data['password']),
        ]);

        return redirect()->route('owner.akun_mitra')->with('sukses', 'Akun mitra berhasil dibuat.');
    }

    /**
     * Menghapus akun mitra.
     */
    public function akunMitraHapus(int $id)
    {
        AkunMitra::query()->whereKey($id)->delete();

        return redirect()->route('owner.akun_mitra')->with('sukses', 'Akun mitra berhasil dihapus.');
    }
}
