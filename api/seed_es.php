<?php
/**
 * PENYIAP SISTEM PAKAR  -  buka di browser:
 *   http://localhost/sangcok/api/seed_es.php
 *
 * Mengisi basis pengetahuan: gejala, diagnosa, dan aturan JIKA-MAKA
 * beserta faktor kepastian dari pakar.
 *
 * Aman dijalankan berulang kali. Gejala dan diagnosa ditimpa supaya
 * kalimatnya ikut terbarui, tapi aturan yang sudah pernah diubah admin
 * lewat halaman basis pengetahuan TIDAK ditimpa.
 */

declare(strict_types=1);

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/lib/response.php";
require_once __DIR__ . "/lib/auth.php";
require_once __DIR__ . "/lib/order_flow.php";   // label_status() dipakai pengumpul fakta
require_once __DIR__ . "/lib/knowledge.php";
require_once __DIR__ . "/lib/mis.php";
require_once __DIR__ . "/lib/dss.php";
require_once __DIR__ . "/lib/es.php";

$pdo   = db();
$pesan = [];

pastikan_tabel_es($pdo);
$pesan[] = "Tabel <code>es_gejala</code>, <code>es_diagnosa</code>, <code>es_aturan</code>, "
    . "dan <code>es_konsultasi</code> siap.";

/* ===================================================================
 *  GEJALA  -  apa yang bisa diamati sistem
 *
 *  Lapisan menunjukkan dari mana fakta itu diambil. Gejala berlapisan
 *  TANYA tidak bisa dideteksi sendiri oleh sistem, jadi ditanyakan saat
 *  konsultasi terpandu.
 * =================================================================== */
$gejala = [
    // ----------------------------------------------- TPS
    ["G01", "TPS", "Ada produk aktif yang stoknya nol", null,
     "Dibaca dari tabel produk: masih tayang di katalog tapi stok 0."],
    ["G02", "TPS", "Ada produk yang stoknya di bawah batas minimum", null,
     "Stok masih ada, tapi sudah menyentuh stok_minimum yang kamu tetapkan."],
    ["G03", "TPS", "Ada pembayaran yang menunggu diverifikasi", null,
     "Pembeli sudah mengaku membayar, staff belum menyahkan."],
    ["G04", "TPS", "Ada pesanan menggantung lebih dari dua hari", null,
     "Belum selesai dan belum dibatalkan, sehingga stoknya ikut terkunci."],

    // ----------------------------------------------- MIS
    ["G05", "MIS", "Omzet turun dibanding periode sebelumnya", null,
     "Perbandingan periode berjalan dengan periode sepanjang itu sebelumnya."],
    ["G06", "MIS", "Tingkat pembatalan pesanan tinggi", null,
     "Dihitung dari jumlah pesanan batal dibagi seluruh pesanan."],
    ["G07", "MIS", "Pelanggan langganan lama tidak kembali", null,
     "Pernah belanja berulang, tapi lewat 60 hari tidak ada pembelian lagi."],
    ["G08", "MIS", "Ada produk dengan margin terlalu tipis", null,
     "Selisih harga jual dan harga modal di bawah 20%."],
    ["G09", "MIS", "Ada produk tidak terjual sama sekali dalam 60 hari", null,
     "Stoknya ada dan masih tayang, tapi belum ada yang membeli."],

    // ----------------------------------------------- DSS
    ["G10", "DSS", "Ramalan permintaan menunjukkan penurunan", null,
     "Hasil model peramalan tujuh hari ke depan dibanding tujuh hari terakhir."],
    ["G11", "DSS", "Ada produk yang sudah menyentuh titik pesan", null,
     "Dihitung model pengadaan dari permintaan harian dan lama pengadaan."],
    ["G12", "DSS", "Titik impas belum tercapai", null,
     "Volume penjualan belum menutup biaya tetap pada periode ini."],
    ["G13", "DSS", "Harga sekarang di bawah titik paling menguntungkan", null,
     "Dihitung dari elastisitas harga dan margin kontribusi."],

    // ----------------------------------------------- KMS
    ["G14", "KMS", "Ada panduan menunggu keputusan admin lebih dari seminggu", null,
     "Artikel berstatus diajukan yang belum diputuskan admin."],
    ["G15", "KMS", "Ada panduan dikembalikan yang belum diperbaiki", null,
     "Artikel berstatus ditolak dan dibiarkan begitu saja."],

    // ----------------------------------------------- OAS
    ["G16", "OAS", "Ada akun pegawai aktif yang lama tidak masuk", null,
     "Akun masih aktif tapi lebih dari 14 hari tidak login, atau belum pernah sama sekali."],
    ["G17", "OAS", "Beban kerja antar pegawai timpang", null,
     "Selisih jumlah pesanan yang ditangani antara yang tersibuk dan yang paling sepi."],

    // ------------------------------- TANYA (konsultasi terpandu)
    ["G20", "TANYA", "Pembeli mengeluh keripik tidak renyah",
     "Apakah ada pembeli yang mengeluh keripiknya melempem atau tidak renyah?",
     "Keluhan lewat pesan, telepon, atau disampaikan langsung ke staff."],
    ["G21", "TANYA", "Ada keluhan bau atau rasa tengik",
     "Apakah ada keluhan soal bau minyak lama, rasa pahit, atau aroma tidak sedap?",
     "Ini tanda mutu, berbeda dengan sekadar berkurang renyah."],
    ["G22", "TANYA", "Kemasan sering sampai dalam keadaan rusak",
     "Apakah kemasan sering sampai ke pembeli dalam keadaan penyok, sobek, atau bocor?",
     "Termasuk kemasan yang segelnya terbuka saat diterima."],
    ["G23", "TANYA", "Tempat penyimpanan lembap atau dekat sumber uap",
     "Apakah gudang atau rak penyimpanan lembap, atau dekat kompor dan wastafel?",
     "Udara lembap adalah penyebab paling sering keripik kehilangan renyah."],
    ["G24", "TANYA", "Stok lama menumpuk sebelum terjual",
     "Apakah barang sering tersimpan lama di gudang sebelum akhirnya terjual?",
     "Makin lama tersimpan, makin besar peluang mutunya turun."],
    ["G25", "TANYA", "Pembeli mengeluh pengiriman lambat",
     "Apakah ada keluhan soal pesanan yang lama sampai?",
     "Hitung dari waktu pembayaran disahkan sampai paket diterima."],
    ["G26", "TANYA", "Pesanan pernah salah isi atau salah kirim",
     "Apakah pernah terjadi salah isi paket atau salah alamat kirim?",
     "Termasuk jumlah yang kurang atau varian yang tertukar."],
    ["G27", "TANYA", "Staff kesulitan menemukan panduan kerja",
     "Apakah staff sering bertanya hal yang sebenarnya sudah ada panduannya?",
     "Tanda panduan belum lengkap, atau ada tapi tidak ketemu."],
];

$simpanGejala = $pdo->prepare(
    "INSERT INTO es_gejala (kode, nama, pertanyaan, lapisan, keterangan)
     VALUES (?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE nama = VALUES(nama), pertanyaan = VALUES(pertanyaan),
                             lapisan = VALUES(lapisan), keterangan = VALUES(keterangan)"
);
foreach ($gejala as [$kode, $lapisan, $nama, $tanya, $ket]) {
    $simpanGejala->execute([$kode, $nama, $tanya, $lapisan, $ket]);
}
$pesan[] = "<b>" . count($gejala) . "</b> gejala disiapkan, tersebar di lima lapisan.";

/* ===================================================================
 *  DIAGNOSA  -  kesimpulan yang bisa ditarik
 *
 *  Tiap diagnosa boleh menunjuk satu artikel panduan di KMS. Itulah
 *  sambungan nyata antara sistem pakar dan pengetahuan tim: kesimpulan
 *  tidak berhenti sebagai nasihat, tapi langsung mengarahkan ke bacaan
 *  yang sudah ditulis dan disetujui sendiri oleh tim.
 * =================================================================== */

/** Cari id artikel dari slug-nya, boleh tidak ada. */
function id_panduan(PDO $pdo, ?string $slug): ?int
{
    if (!$slug) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT id_pengetahuan FROM pengetahuan WHERE slug = ? LIMIT 1");
    $stmt->execute([$slug]);
    $id = $stmt->fetchColumn();

    return $id ? (int) $id : null;
}

$diagnosa = [
    ["D01", "Krisis ketersediaan stok", "kritis",
     "Beberapa produk kehabisan atau hampir kehabisan stok sekaligus. Pesanan yang masuk "
     . "berisiko gagal, dan pembeli yang kecewa biasanya tidak memberi kesempatan kedua.",
     "Buka panel pengadaan, dahulukan produk berstatus pesan sekarang. Untuk yang stoknya "
     . "benar-benar nol, nonaktifkan sementara dari katalog supaya tidak ada pesanan masuk "
     . "untuk barang yang tidak ada.",
     null, "/manager/dss?tab=pengadaan"],

    ["D02", "Penjualan sedang melemah", "perhatian",
     "Omzet menurun dan model peramalan memperkirakan penurunan berlanjut. Ini belum tentu "
     . "soal produk, bisa juga soal musim atau perhatian pembeli yang berpindah.",
     "Telusuri laporan penjualan untuk melihat kategori mana yang paling turun, lalu "
     . "pertimbangkan promosi pada produk andalan. Tahan dulu pengadaan yang tidak mendesak.",
     null, "/manager/mis?tab=penjualan"],

    ["D03", "Operasional tersendat di verifikasi pembayaran", "kritis",
     "Pembayaran menumpuk menunggu disahkan, dan pesanan ikut tertahan di belakangnya. "
     . "Pembeli sudah membayar tapi belum mendapat kepastian apa pun dari kita.",
     "Minta staff memeriksa mutasi rekening dan menyahkan pembayaran hari ini juga. "
     . "Kalau sering berulang, tinjau lagi pembagian tugas di jam sibuk.",
     "sop-verifikasi-pembayaran-transfer", "/staff/pesanan"],

    ["D04", "Harga jual belum pada titik paling menguntungkan", "perhatian",
     "Model memperkirakan laba masih bisa naik pada harga yang lebih tinggi, dan sebagian "
     . "produk marginnya tipis sekali.",
     "Jalankan simulasi harga untuk melihat perkiraan akibatnya, lalu naikkan secara "
     . "bertahap sambil mengamati reaksi pembeli. Jangan langsung ke angka optimum.",
     null, "/manager/dss?tab=simulasi"],

    ["D05", "Modal mengendap di produk yang lambat terjual", "perhatian",
     "Ada barang yang stoknya ada tapi tidak bergerak. Uang yang tertahan di sana tidak "
     . "bisa diputar untuk produk yang justru dicari pembeli.",
     "Lihat peringkat produk, lalu untuk yang skornya terbawah pilih satu: dipaketkan "
     . "dengan produk andalan, diturunkan harganya, atau dihentikan sementara.",
     null, "/manager/dss?tab=saw"],

    ["D06", "Risiko kehilangan pelanggan lama", "perhatian",
     "Pelanggan yang dulu belanja berulang kali sudah lama tidak kembali. Menahan pelanggan "
     . "lama jauh lebih murah daripada mencari yang baru.",
     "Buka daftar pelanggan yang perlu dihubungi di panel MIS, lalu sapa mereka dengan "
     . "tawaran yang masuk akal. Periksa juga apakah keluhan mereka dulu pernah ditangani.",
     null, "/manager/mis?tab=pelanggan"],

    ["D07", "Toko belum menutup biaya tetap", "kritis",
     "Volume penjualan belum sampai titik impas, jadi pada periode ini toko masih menanggung "
     . "selisihnya sendiri.",
     "Dorong penjualan produk bermargin tinggi, atau tinjau biaya tetap yang bisa ditekan. "
     . "Lihat berapa unit lagi yang dibutuhkan di panel titik impas.",
     null, "/manager/dss?tab=impas"],

    ["D08", "Masalah penyimpanan produk", "perhatian",
     "Keluhan soal keripik yang tidak renyah hampir selalu bersumber dari udara lembap, "
     . "bukan dari produknya. Kemasan yang tidak rapat atau gudang yang lembap cukup untuk "
     . "menghabiskan renyahnya dalam hitungan jam.",
     "Periksa tempat penyimpanan: harus kering, teduh, jauh dari kompor dan wastafel. "
     . "Pastikan kemasan ditutup rapat setelah dibuka. Panduan lengkapnya sudah ditulis tim.",
     "cara-menyimpan-keripik-pisang-supaya-tetap-renyah", null],

    ["D09", "Mutu produk menurun", "kritis",
     "Bau tengik dan rasa pahit berbeda dengan sekadar berkurang renyah. Itu tanda minyaknya "
     . "sudah rusak, dan produk seperti itu tidak boleh sampai ke pembeli.",
     "Hentikan penjualan batch yang bersangkutan hari ini juga, periksa tanggal produksinya, "
     . "dan perpendek waktu simpan sebelum dijual. Hubungi pembeli yang sudah terlanjur menerima.",
     "berapa-lama-keripik-sangcok-bertahan", "/staff/stok"],

    ["D10", "Alur pengiriman bermasalah", "perhatian",
     "Keluhan soal pesanan yang lama sampai atau salah isi menunjuk pada tahap pengemasan "
     . "dan penyerahan ke kurir, bukan pada produknya.",
     "Telusuri tahap mana yang paling lama di panel operasional MIS, lalu rapikan urutan "
     . "kerjanya. Pastikan paket diperiksa ulang sebelum diserahkan ke kurir.",
     "alur-pesanan-dari-checkout-sampai-paket-sampai", "/manager/mis?tab=operasional"],

    ["D11", "Pengetahuan tim tidak terawat", "info",
     "Panduan menumpuk menunggu keputusan, atau sudah dikembalikan tapi dibiarkan. Akibatnya "
     . "pengetahuan yang sudah ditulis tidak pernah sampai ke orang yang membutuhkannya.",
     "Buka pusat pengetahuan dan putuskan antrean yang menunggu. Untuk artikel yang "
     . "dikembalikan, ingatkan penulisnya supaya segera diperbaiki.",
     null, "/admin/pengetahuan"],

    ["D12", "Beban kerja tim tidak merata", "perhatian",
     "Satu orang menangani jauh lebih banyak pesanan daripada yang lain, sementara ada akun "
     . "pegawai yang hampir tidak dipakai. Ini membuat yang sibuk cepat lelah dan yang "
     . "menganggur kehilangan kebiasaan kerja.",
     "Periksa pembagian giliran di halaman akun dan tim. Kalau ada akun yang memang sudah "
     . "tidak dipakai, nonaktifkan saja supaya datanya tidak menyesatkan.",
     null, "/manager/tim"],
];

$simpanDiagnosa = $pdo->prepare(
    "INSERT INTO es_diagnosa (kode, nama, tingkat, penjelasan, saran, id_pengetahuan, tautan_panel)
     VALUES (?, ?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE nama = VALUES(nama), tingkat = VALUES(tingkat),
                             penjelasan = VALUES(penjelasan), saran = VALUES(saran),
                             id_pengetahuan = VALUES(id_pengetahuan),
                             tautan_panel = VALUES(tautan_panel)"
);

$tertaut = 0;
foreach ($diagnosa as [$kode, $nama, $tingkat, $jelas, $saran, $slug, $panel]) {
    $idPanduan = id_panduan($pdo, $slug);
    if ($idPanduan) {
        $tertaut++;
    }
    $simpanDiagnosa->execute([$kode, $nama, $tingkat, $jelas, $saran, $idPanduan, $panel]);
}
$pesan[] = "<b>" . count($diagnosa) . "</b> diagnosa disiapkan, <b>$tertaut</b> di antaranya "
    . "ditautkan ke artikel panduan di KMS.";

/* ===================================================================
 *  ATURAN  -  JIKA gejala MAKA diagnosa, dengan CF pakar
 *
 *  Angka CF mewakili seberapa kuat gejala itu menunjuk ke kesimpulan
 *  menurut penilaian pakar. 0,9 berarti hampir pasti, 0,3 berarti sekadar
 *  petunjuk lemah yang baru berarti kalau ditemani gejala lain.
 * =================================================================== */
$aturan = [
    // D01 krisis stok
    ["D01", "G01", 0.90, "Stok nol adalah bukti paling langsung."],
    ["D01", "G11", 0.80, "Model pengadaan sudah menyatakan harus pesan sekarang."],
    ["D01", "G02", 0.50, "Menipis saja belum krisis, tapi memperkuat kalau ada gejala lain."],

    // D02 penjualan melemah
    ["D02", "G05", 0.85, "Penurunan omzet adalah tanda utama."],
    ["D02", "G10", 0.70, "Ramalan ikut menurun berarti bukan sekadar gejolak sesaat."],
    ["D02", "G09", 0.40, "Produk yang diam menunjukkan daya tarik katalog melemah."],
    ["D02", "G07", 0.35, "Pelanggan lama pergi ikut menggerus penjualan."],

    // D03 verifikasi tersendat
    ["D03", "G03", 0.90, "Pembayaran menumpuk adalah bukti langsung."],
    ["D03", "G04", 0.60, "Pesanan menggantung biasanya tertahan di tahap ini."],

    // D04 harga belum optimal
    ["D04", "G13", 0.80, "Model harga menunjukkan ada ruang kenaikan."],
    ["D04", "G08", 0.65, "Margin tipis memperkuat dugaan harga terlalu rendah."],

    // D05 modal mengendap
    ["D05", "G09", 0.85, "Produk tidak terjual 60 hari adalah bukti utama."],
    ["D05", "G24", 0.70, "Pengamatan langsung bahwa stok menumpuk lama."],
    ["D05", "G02", 0.20, "Petunjuk lemah, bisa juga karena pengadaan memang pas."],

    // D06 risiko kehilangan pelanggan
    ["D06", "G07", 0.90, "Pelanggan langganan yang menghilang adalah tanda paling jelas."],
    ["D06", "G06", 0.50, "Pembatalan tinggi sering mendahului pelanggan berhenti belanja."],
    ["D06", "G25", 0.45, "Keluhan pengiriman adalah alasan umum pembeli tidak kembali."],

    // D07 belum menutup biaya tetap
    ["D07", "G12", 0.90, "Perhitungan titik impas menyatakannya langsung."],
    ["D07", "G05", 0.40, "Omzet turun mempersulit mencapai titik impas."],
    ["D07", "G08", 0.35, "Margin tipis membuat tiap unit menyumbang sedikit."],

    // D08 masalah penyimpanan
    ["D08", "G20", 0.85, "Keluhan tidak renyah hampir selalu soal penyimpanan."],
    ["D08", "G23", 0.80, "Tempat lembap adalah penyebab paling sering."],
    ["D08", "G22", 0.50, "Kemasan rusak membuat udara masuk."],
    ["D08", "G24", 0.40, "Makin lama tersimpan, makin besar peluang melempem."],

    // D09 mutu menurun
    ["D09", "G21", 0.90, "Bau tengik adalah tanda minyak sudah rusak."],
    ["D09", "G24", 0.60, "Simpanan terlalu lama mempercepat ketengikan."],
    ["D09", "G23", 0.40, "Lembap dan panas mempercepat kerusakan minyak."],

    // D10 alur pengiriman
    ["D10", "G25", 0.80, "Keluhan lambat menunjuk langsung ke tahap pengiriman."],
    ["D10", "G26", 0.70, "Salah isi menunjukkan masalah di pengemasan."],
    ["D10", "G04", 0.60, "Pesanan menggantung terlihat juga di catatan sistem."],
    ["D10", "G22", 0.40, "Kemasan rusak bisa terjadi saat penanganan kurir."],

    // D11 pengetahuan tidak terawat
    ["D11", "G14", 0.75, "Antrean panduan yang menumpuk adalah bukti utama."],
    ["D11", "G27", 0.70, "Staff bertanya hal yang sudah ada panduannya."],
    ["D11", "G15", 0.60, "Panduan dikembalikan tapi dibiarkan."],

    // D12 beban kerja timpang
    ["D12", "G17", 0.85, "Selisih beban kerja terbaca langsung dari catatan."],
    ["D12", "G16", 0.60, "Akun yang tidak dipakai membuat beban jatuh ke yang lain."],
    ["D12", "G04", 0.30, "Pesanan menggantung bisa jadi akibat kekurangan tangan."],
];

// Aturan yang pernah disentuh admin dibiarkan apa adanya, supaya hasil
// penyetelan pakar tidak hilang hanya karena halaman ini dibuka lagi.
$sudahDiubah = [];
foreach ($pdo->query(
    "SELECT kode_diagnosa, kode_gejala FROM es_aturan WHERE diubah_oleh IS NOT NULL"
) as $r) {
    $sudahDiubah[$r["kode_diagnosa"] . "|" . $r["kode_gejala"]] = true;
}

$simpanAturan = $pdo->prepare(
    "INSERT INTO es_aturan (kode_diagnosa, kode_gejala, cf_pakar, catatan)
     VALUES (?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE cf_pakar = VALUES(cf_pakar), catatan = VALUES(catatan)"
);

$dibuat = 0;
$dilewati = 0;
foreach ($aturan as [$d, $g, $cf, $catatan]) {
    if (isset($sudahDiubah["$d|$g"])) {
        $dilewati++;
        continue;
    }
    $simpanAturan->execute([$d, $g, $cf, $catatan]);
    $dibuat++;
}

$pesan[] = "<b>$dibuat</b> aturan JIKA-MAKA disiapkan."
    . ($dilewati > 0 ? " <b>$dilewati</b> aturan yang pernah disetel admin tidak ditimpa." : "");

/* ===================================================================
 *  PEMERIKSAAN: jalankan mesin inferensi sekali
 * =================================================================== */
$basis = es_basis($pdo);
$dari   = date("Y-m-d", strtotime("-29 day"));
$sampai = date("Y-m-d");

$daftarFakta = es_kumpulkan_fakta($pdo, $dari, $sampai, 30);
$peta = [];
foreach ($daftarFakta as $f) {
    $peta[$f["kode"]] = $f["cf"];
}

$hasil = es_runut_maju($peta, $basis["aturan"]);
arsort($hasil);

$terdeteksi = array_values(array_filter($daftarFakta, static fn($f) => $f["ada"]));

$kesimpulan = [];
foreach ($hasil as $kode => $h) {
    if ($h["cf"] >= ES_AMBANG_TAMPIL && isset($basis["diagnosa"][$kode])) {
        $kesimpulan[] = [
            "kode"    => $kode,
            "nama"    => $basis["diagnosa"][$kode]["nama"],
            "tingkat" => $basis["diagnosa"][$kode]["tingkat"],
            "cf"      => $h["cf"],
            "gejala"  => count($h["jejak"]),
        ];
    }
}
usort($kesimpulan, static fn($a, $b) => $b["cf"] <=> $a["cf"]);

/* --------------------------------------------- data untuk tampilan */
$perLapisan = [];
foreach ($daftarFakta as $f) {
    $perLapisan[$f["lapisan"]]["total"] = ($perLapisan[$f["lapisan"]]["total"] ?? 0) + 1;
    if ($f["ada"]) {
        $perLapisan[$f["lapisan"]]["ada"] = ($perLapisan[$f["lapisan"]]["ada"] ?? 0) + 1;
    }
}

$petaGejala = $basis["gejala"];

?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Penyiap Sistem Pakar Sangcok</title>
  <style>
    body { font-family: system-ui, "Segoe UI", sans-serif; background: #fdf7f3; margin: 0; padding: 40px 20px; color: #241a14; }
    .box { max-width: 940px; margin: auto; background: #fff; border-radius: 18px; padding: 32px; box-shadow: 0 18px 40px rgba(214,86,32,.12); }
    h1 { margin: 0 0 6px; font-size: 24px; }
    h2 { font-size: 16px; margin: 30px 0 10px; }
    p.sub { margin: 0 0 20px; color: #8b7566; line-height: 1.75; }
    li { margin-bottom: 8px; line-height: 1.65; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 14px; }
    th, td { text-align: left; padding: 9px 12px; border-bottom: 1px solid #f0e2d8; vertical-align: top; }
    th { background: #fff1e8; }
    td.angka { text-align: right; white-space: nowrap; }
    code { background: #fff1e8; padding: 2px 6px; border-radius: 6px; font-size: 13px; }
    .lapis { display: flex; gap: 10px; flex-wrap: wrap; margin: 16px 0 24px; }
    .lapis div { flex: 1; min-width: 132px; border: 1px solid #f0e2d8; border-radius: 12px; padding: 12px 14px; background: #fff8f4; }
    .lapis b { display: block; font-size: 13px; }
    .lapis span { font-size: 12px; color: #8b7566; }
    .lapis .aktif { background: #e6f7ed; border-color: #16a34a; }
    .tag { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; white-space: nowrap; }
    .kritis { background: #fdeaea; color: #dc2626; }
    .perhatian { background: #fff3e0; color: #d97706; }
    .info { background: #e6efff; color: #2563eb; }
    .bar { display: inline-block; height: 8px; border-radius: 999px; background: #f2622a; vertical-align: middle; }
    a.btn { display: inline-block; margin: 8px 8px 0 0; background: #f2622a; color: #fff; padding: 10px 18px; border-radius: 10px; text-decoration: none; font-size: 14px; }
    a.btn.abu { background: #fff1e8; color: #b3400f; }
    .catatan { background: #fff3e0; border-left: 4px solid #d97706; padding: 14px 16px; border-radius: 8px; margin-top: 20px; line-height: 1.7; font-size: 14px; }
  </style>
</head>
<body>
  <div class="box">
    <h1>Sistem Pakar Sangcok siap</h1>
    <p class="sub">
      Lapisan paling atas. Mengumpulkan fakta dari kelima lapisan di bawahnya,
      menjalankannya lewat aturan JIKA-MAKA yang ditulis pakar, lalu menarik
      kesimpulan lengkap dengan alasan dan langkah penanganannya.
    </p>

    <div class="lapis">
      <?php foreach (["TPS", "OAS", "KMS", "MIS", "DSS"] as $kode) :
          $info = ES_LAPISAN[$kode];
          $n = $perLapisan[$kode] ?? ["total" => 0, "ada" => 0]; ?>
        <div class="<?= ($n["ada"] ?? 0) > 0 ? "aktif" : "" ?>">
          <b><?= $info["ikon"] ?> <?= $kode ?></b>
          <span><?= (int) ($n["ada"] ?? 0) ?> dari <?= (int) ($n["total"] ?? 0) ?> gejala terdeteksi</span>
        </div>
      <?php endforeach; ?>
      <div><b>🧠 ES</b><span><?= count($kesimpulan) ?> kesimpulan ditarik</span></div>
    </div>

    <ul>
      <?php foreach ($pesan as $p) : ?>
        <li><?= $p ?></li>
      <?php endforeach; ?>
    </ul>

    <h2>Gejala yang sedang terdeteksi</h2>
    <p class="sub" style="margin-bottom:0">
      Dikumpulkan otomatis dari database, rentang <code><?= $dari ?></code> sampai
      <code><?= $sampai ?></code>. Angka CF menunjukkan seberapa pasti gejala itu ada.
    </p>
    <table>
      <tr><th>Kode</th><th>Lapisan</th><th>Gejala</th><th class="angka">CF</th><th>Bukti</th></tr>
      <?php if (!$terdeteksi) : ?>
        <tr><td colspan="5" style="color:#8b7566">Tidak ada gejala terdeteksi. Keadaan toko terkendali.</td></tr>
      <?php endif; ?>
      <?php foreach ($terdeteksi as $f) : ?>
        <tr>
          <td><code><?= $f["kode"] ?></code></td>
          <td><?= ES_LAPISAN[$f["lapisan"]]["ikon"] ?> <?= $f["lapisan"] ?></td>
          <td><?= htmlspecialchars($petaGejala[$f["kode"]]["nama"] ?? $f["kode"]) ?></td>
          <td class="angka"><?= number_format($f["cf"], 2, ",", ".") ?></td>
          <td style="color:#6b5848"><?= htmlspecialchars($f["bukti"]) ?></td>
        </tr>
      <?php endforeach; ?>
    </table>

    <h2>Kesimpulan yang ditarik sistem</h2>
    <table>
      <tr><th>Kode</th><th>Diagnosa</th><th>Tingkat</th><th class="angka">Keyakinan</th><th>Dari berapa gejala</th></tr>
      <?php if (!$kesimpulan) : ?>
        <tr><td colspan="5" style="color:#8b7566">Belum ada kesimpulan yang melewati ambang keyakinan.</td></tr>
      <?php endif; ?>
      <?php foreach ($kesimpulan as $k) :
          $y = es_tingkat_keyakinan($k["cf"]); ?>
        <tr>
          <td><code><?= $k["kode"] ?></code></td>
          <td><?= htmlspecialchars($k["nama"]) ?></td>
          <td><span class="tag <?= $k["tingkat"] ?>"><?= $k["tingkat"] ?></span></td>
          <td class="angka">
            <span class="bar" style="width:<?= max(6, (int) ($k["cf"] * 60)) ?>px"></span>
            <b><?= $y["persen"] ?>%</b>
            <div style="color:#8b7566;font-size:12px"><?= $y["label"] ?></div>
          </td>
          <td><?= $k["gejala"] ?> gejala</td>
        </tr>
      <?php endforeach; ?>
    </table>

    <?php if (!$terdeteksi) : ?>
      <div class="catatan">
        <b>Tidak ada gejala yang terdeteksi.</b> Itu kabar baik, tapi kalau kamu ingin
        melihat sistem pakarnya bekerja, pastikan ada data transaksi yang cukup lewat
        <a href="seed_mis.php">seed_mis.php</a>.
      </div>
    <?php endif; ?>

    <h2>Tindakan</h2>
    <a class="btn" href="?">Periksa ulang</a>
    <a class="btn abu" href="seed_dss.php">Penyiap DSS</a>
    <a class="btn abu" href="seed_mis.php">Penyiap MIS</a>
    <a class="btn abu" href="seed_knowledge.php">Penyiap Pengetahuan</a>
    <a class="btn abu" href="seed_users.php">Akun</a>

    <p class="sub" style="margin-top:20px">
      Endpoint <code>es.php</code> butuh login staff ke atas, jadi membukanya langsung
      di browser akan dibalas "Sesi tidak valid". Mengubah basis pengetahuan dikunci
      untuk admin.
    </p>
  </div>
</body>
</html>
