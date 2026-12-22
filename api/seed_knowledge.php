<?php
/**
 * PENGISI CONTOH ARTIKEL PENGETAHUAN  -  buka di browser:
 *   http://localhost/sangcok/api/seed_knowledge.php
 *
 * Skrip ini membuat tabel `pengetahuan` kalau belum ada, lalu mengisi
 * contoh artikel yang nyambung dengan toko keripik pisang Sangcok.
 * Artikel yang slug-nya sudah ada TIDAK ditimpa, jadi tulisan yang kamu
 * bikin sendiri aman kalau halaman ini dibuka lagi.
 *
 * Statusnya sengaja dibuat bermacam-macam supaya alur persetujuan
 * langsung kelihatan: ada yang sudah tayang, ada yang masih menunggu
 * keputusan admin, ada draf, dan ada yang dikembalikan.
 */

declare(strict_types=1);

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/lib/auth.php";
require_once __DIR__ . "/lib/knowledge.php";

$pdo = db();
pastikan_tabel_pengetahuan($pdo);

/* --------------------------------------------- cari penulis contoh */
function id_pengguna(PDO $pdo, string $email): ?int
{
    $stmt = $pdo->prepare("SELECT id_pengguna FROM pengguna WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $id = $stmt->fetchColumn();

    return $id ? (int) $id : null;
}

function id_peran(PDO $pdo, string $role): ?int
{
    $stmt = $pdo->prepare("SELECT id_pengguna FROM pengguna WHERE role = ? ORDER BY id_pengguna LIMIT 1");
    $stmt->execute([$role]);
    $id = $stmt->fetchColumn();

    return $id ? (int) $id : null;
}

$ADMIN   = id_pengguna($pdo, "admin@sangcok.id")   ?? id_peran($pdo, "admin");
$MANAGER = id_pengguna($pdo, "manager@sangcok.id") ?? id_peran($pdo, "manager");
$STAFF1  = id_pengguna($pdo, "staff@sangcok.id")   ?? id_peran($pdo, "staff");
$STAFF2  = id_pengguna($pdo, "staff2@sangcok.id")  ?? $STAFF1;

if (!$ADMIN) {
    http_response_code(500);
    echo "<h2>Jalankan dulu seed_users.php</h2>";
    echo "<p>Belum ada akun admin di tabel <code>pengguna</code>. Buka ";
    echo "<a href='seed_users.php'>seed_users.php</a> lebih dulu, lalu kembali ke sini.</p>";
    exit;
}

/* ------------------------------------------------ daftar contoh artikel */
$artikel = [

/* ============================ TAYANG UNTUK CUSTOMER ============================ */
[
    "judul"     => "Cara memilih varian keripik pisang yang tepat",
    "kategori"  => "panduan_belanja",
    "status"    => "terbit",
    "penulis"   => $ADMIN,
    "ringkasan" => "Bingung mau pilih rasa yang mana? Tiga pertanyaan sederhana ini biasanya sudah cukup untuk menentukan varian yang paling cocok buat kamu.",
    "isi" => <<<TEKS
Sangcok punya banyak varian, dan pembeli baru sering bingung harus mulai dari mana. Sebetulnya cukup jawab tiga pertanyaan di bawah ini.

## 1. Dimakan sendiri atau untuk dibagikan?

Kalau untuk camilan sendiri di rumah, ambil satu varian yang paling kamu suka dalam ukuran besar. Lebih hemat dan tidak cepat habis.

Kalau untuk dibagikan di kantor atau dibawa ke acara keluarga, ambil beberapa varian dalam ukuran kecil. Selera orang berbeda-beda, dan pilihan yang beragam membuat semua orang kebagian yang cocok.

## 2. Suka manis, gurih, atau pedas?

- **Rasa Manis** cocok untuk yang suka camilan ringan, aman untuk anak-anak, dan paling banyak dipesan pembeli pertama kali.
- **Rasa Gurih** pas untuk teman kerja atau teman nonton. Rasanya asin ringan, tidak bikin enek meski dimakan banyak.
- **Rasa Pedas** untuk yang memang cari sensasi. Kalau ragu, pesan ukuran paling kecil dulu untuk mencoba tingkat pedasnya.

## 3. Dimakan kapan?

Kalau akan dimakan dalam seminggu, bebas pilih apa saja. Kalau untuk stok sebulan atau untuk oleh-oleh yang dibawa jauh, pilih kemasan yang masih rapat dan simpan sesuai panduan penyimpanan kami.

## Masih ragu?

Ambil paket bundling. Isinya beberapa varian sekaligus dalam porsi kecil, jadi kamu bisa mencoba semuanya dulu sebelum menentukan favorit. Banyak pelanggan tetap kami memulai dari sana.
TEKS,
],

[
    "judul"     => "Berapa banyak keripik untuk acara kantor atau hajatan",
    "kategori"  => "panduan_belanja",
    "status"    => "terbit",
    "penulis"   => $MANAGER,
    "ringkasan" => "Patokan jumlah pesanan berdasarkan jumlah tamu, supaya tidak kurang di tengah acara dan tidak bersisa terlalu banyak.",
    "isi" => <<<TEKS
Pertanyaan yang paling sering masuk ke kami menjelang akhir tahun: untuk sekian orang, perlu pesan berapa banyak? Ini patokan yang kami pakai sendiri.

## Patokan dasar

Satu orang dewasa rata-rata menghabiskan sekitar satu genggam besar keripik dalam sekali acara, atau kira-kira 60 sampai 80 gram.

- **20 tamu** sekitar 1,5 kg, atau 8 sampai 10 bungkus ukuran sedang
- **50 tamu** sekitar 3,5 kg, atau 20 bungkus ukuran sedang
- **100 tamu** sekitar 7 kg, dan sebaiknya pesan campuran beberapa varian

## Kapan perlu dilebihkan

Tambahkan sekitar 20 persen dari hitungan di atas kalau:

- acaranya berlangsung lebih dari tiga jam
- keripik jadi satu-satunya camilan yang disediakan
- tamunya banyak anak-anak, yang biasanya bolak-balik mengambil

## Kapan bisa dikurangi

Kurangi sekitar 20 persen kalau ada makanan berat yang disajikan, atau kalau keripik hanya jadi pelengkap di meja bersama camilan lain.

## Saran dari kami

Pesan setidaknya tiga hari sebelum acara. Untuk pesanan besar di atas 5 kg, stok varian tertentu kadang perlu kami siapkan dulu, dan jeda beberapa hari membuat kami bisa mengemasnya dalam keadaan paling segar.
TEKS,
],

[
    "judul"     => "Cara menyimpan keripik pisang supaya tetap renyah",
    "kategori"  => "penyimpanan",
    "status"    => "terbit",
    "penulis"   => $STAFF1,
    "ringkasan" => "Keripik yang melempem hampir selalu karena udara lembap, bukan karena produknya. Ini cara menyimpan yang kami pakai di gudang sendiri.",
    "isi" => <<<TEKS
Musuh utama keripik pisang cuma satu: udara lembap. Begitu kemasan terbuka dan dibiarkan, keripik akan menyerap uap air dari udara dan kehilangan bunyi kriuknya dalam hitungan jam.

## Yang sebaiknya dilakukan

1. Setelah dibuka, keluarkan udara dari kemasan lalu lipat rapat bagian atasnya dan jepit dengan klip.
2. Kalau keripik akan dimakan lebih dari dua hari, pindahkan ke toples kaca atau plastik yang tutupnya rapat.
3. Simpan di tempat yang teduh dan kering, misalnya lemari dapur bagian atas.
4. Kalau punya silica gel dari kemasan makanan lain yang masih bersih, letakkan satu di dalam toples.

## Yang sebaiknya dihindari

- **Jangan simpan di kulkas.** Banyak yang mengira ini membuat awet, padahal begitu dikeluarkan akan muncul embun yang justru membuat keripik cepat lembek.
- **Jangan taruh di dekat kompor atau wastafel.** Dua tempat itu paling sering terkena uap.
- **Jangan biarkan kemasan terbuka semalaman**, walaupun ruangannya ber-AC.

## Kalau sudah terlanjur melempem

Masih bisa diselamatkan. Panaskan oven di suhu rendah sekitar 120 derajat, sebar keripik tipis-tipis di loyang, panggang lima sampai delapan menit, lalu dinginkan sepenuhnya sebelum disimpan lagi. Kalau tidak punya oven, sangrai sebentar di wajan anti lengket tanpa minyak dengan api paling kecil.
TEKS,
],

[
    "judul"     => "Berapa lama keripik Sangcok bertahan",
    "kategori"  => "penyimpanan",
    "status"    => "terbit",
    "penulis"   => $STAFF2,
    "ringkasan" => "Masa simpan kemasan tertutup dan setelah dibuka, plus tanda-tanda keripik yang sudah tidak layak dimakan.",
    "isi" => <<<TEKS
Kami tidak memakai pengawet tambahan, jadi masa simpannya mengikuti cara penyimpanan kamu.

## Kemasan belum dibuka

Sekitar tiga bulan sejak tanggal produksi, kalau disimpan di tempat kering dan tidak terkena sinar matahari langsung. Tanggal produksi tercetak di bagian belakang kemasan.

## Setelah kemasan dibuka

- Dilipat dan dijepit saja: sekitar tiga hari sebelum mulai berkurang renyahnya
- Dipindahkan ke toples kedap udara: dua sampai tiga minggu
- Dibiarkan terbuka: renyahnya hilang dalam sehari

## Tanda sudah tidak layak dimakan

Berkurang renyah itu wajar dan masih aman. Yang perlu diwaspadai adalah:

- bau tengik atau bau minyak lama yang menyengat
- warna berubah gelap tidak merata
- ada bintik putih atau berbulu
- rasa pahit di lidah

Kalau menemukan salah satu tanda di atas, jangan dimakan. Hubungi kami dengan menyertakan kode pesanan, dan kami akan bantu urus penggantiannya.

## Varian mana yang paling awet

Varian gurih dan manis rata-rata bertahan paling lama. Varian yang memakai bumbu basah atau taburan keju cenderung lebih cepat kehilangan renyah, jadi sebaiknya dihabiskan lebih dulu.
TEKS,
],

[
    "judul"     => "Alur pesanan dari checkout sampai paket sampai",
    "kategori"  => "pengiriman",
    "status"    => "terbit",
    "penulis"   => $MANAGER,
    "ringkasan" => "Penjelasan tiap status yang muncul di halaman Pesanan Saya, dan apa yang perlu kamu lakukan di setiap tahap.",
    "isi" => <<<TEKS
Setiap pesanan di Sangcok melewati tahap yang sama, dan statusnya bisa kamu pantau kapan saja lewat menu **Pesanan Saya**.

## Tahapannya

1. **Menunggu pembayaran.** Pesanan sudah masuk dan stok sudah kami kunci untuk kamu. Tinggal selesaikan pembayaran.
2. **Dikonfirmasi.** Pembayaran kamu sudah diperiksa dan disahkan staff kami.
3. **Diproses.** Pesanan sedang disiapkan dan dikemas di gudang.
4. **Siap kirim.** Paket sudah rapi dan menunggu diserahkan ke kurir.
5. **Dikirim.** Paket sudah di jalan menuju alamat kamu.
6. **Selesai.** Paket sudah sampai. Terima kasih sudah belanja.

## Yang perlu kamu lakukan

Kamu hanya perlu bertindak di tahap pertama, yaitu menyelesaikan pembayaran dan menekan tombol konfirmasi. Sisanya kami yang kerjakan, dan status akan berubah sendiri di halaman pesanan kamu.

## Kalau ingin membatalkan

Pembatalan mandiri bisa dilakukan selama status masih **menunggu pembayaran**. Stok otomatis kembali ke sistem begitu pesanan dibatalkan.

Kalau pesanan sudah masuk tahap diproses atau setelahnya, pembatalan perlu dibantu tim kami. Hubungi kami dengan menyebutkan kode pesanan, dan kami akan lihat apakah paketnya masih bisa ditahan.

## Kalau status tidak berubah-ubah

Pesanan yang menunggu pembayaran lebih dari satu jam otomatis masuk daftar pantauan kami. Kalau kamu merasa sudah membayar tapi status belum juga berganti, kirimkan kode pesanan dan bukti transfernya kepada kami.
TEKS,
],

[
    "judul"     => "Cara bayar dan konfirmasi pembayaran",
    "kategori"  => "pengiriman",
    "status"    => "terbit",
    "penulis"   => $STAFF1,
    "ringkasan" => "Metode pembayaran yang kami terima dan langkah mengonfirmasi supaya pesanan cepat diproses.",
    "isi" => <<<TEKS
## Metode yang kami terima

- **Transfer Bank**, cara paling umum dan paling cepat kami verifikasi
- **E-Wallet**
- **QRIS**, tinggal pindai lalu bayar
- **Bayar di Tempat**, khusus wilayah tertentu

## Langkah setelah membayar

1. Buka menu **Pesanan Saya** lalu pilih pesanan yang baru saja kamu buat.
2. Tekan tombol konfirmasi pembayaran.
3. Isi kode referensi transaksi, yaitu nomor yang muncul di bukti transfer atau struk aplikasi pembayaran kamu.
4. Kirim. Status pesanan akan berubah menjadi menunggu verifikasi.

Setelah itu staff kami memeriksanya. Pada jam kerja biasanya selesai dalam waktu kurang dari satu jam.

## Kenapa kode referensi penting

Kode referensi adalah cara kami mencocokkan uang yang masuk dengan pesanan kamu. Tanpa kode itu, transfer yang nominalnya kebetulan sama dengan pesanan lain jadi sulit dibedakan, dan proses verifikasinya ikut molor.

## Kalau salah memasukkan kode

Tidak masalah. Beri tahu kami kode pesanan kamu dan kode referensi yang benar. Staff bisa memperbaikinya di sistem tanpa kamu perlu membuat pesanan baru.
TEKS,
],

[
    "judul"     => "Ongkos kirim dan syarat gratis ongkir",
    "kategori"  => "pengiriman",
    "status"    => "terbit",
    "penulis"   => $ADMIN,
    "ringkasan" => "Sangcok memakai ongkir flat, dan pesanan mulai Rp150.000 bebas ongkos kirim. Ini rincian lengkapnya.",
    "isi" => <<<TEKS
Kami sengaja memakai ongkir flat supaya kamu tidak perlu menebak-nebak biaya sebelum sampai halaman pembayaran.

## Aturannya

- Ongkos kirim **Rp15.000** untuk semua pesanan
- **Gratis ongkir** untuk pesanan dengan subtotal **Rp150.000 ke atas**

Subtotal dihitung dari harga barang saja, sebelum ongkir ditambahkan.

## Cara memanfaatkan gratis ongkir

Kalau keranjang kamu sudah di kisaran Rp130.000, biasanya lebih hemat menambah satu bungkus lagi daripada membayar ongkir. Belanjaannya bertambah, totalnya sering kali malah mirip.

Halaman keranjang menampilkan subtotal secara langsung, jadi kamu bisa melihat sendiri berapa lagi kekurangannya.

## Catatan penting

Semua perhitungan harga, ongkir, dan stok dihitung ulang oleh sistem kami saat checkout. Jadi angka yang kamu bayar dijamin sesuai harga yang berlaku saat itu, bukan harga lama yang tersimpan di browser.
TEKS,
],

/* ========================== MENUNGGU KEPUTUSAN ADMIN ========================== */
[
    "judul"     => "Mengenal kategori rasa keripik Sangcok",
    "kategori"  => "produk",
    "status"    => "diajukan",
    "penulis"   => $STAFF2,
    "ringkasan" => "Penjelasan singkat tiap kategori rasa yang ada di katalog, supaya pembeli baru tidak bingung memilih.",
    "isi" => <<<TEKS
Katalog kami dibagi jadi beberapa kategori. Ini isi masing-masing.

## Rasa Manis

Keripik pisang dengan lapisan gula atau cokelat. Ini kategori yang paling ramah untuk anak-anak dan paling sering dipesan pembeli pertama kali. Rasanya tidak terlalu legit karena kami mengurangi takaran gula dari resep aslinya.

## Rasa Gurih

Asin ringan dengan aroma bawang atau keju. Cocok jadi teman kerja karena tidak bikin cepat enek walaupun dimakan sambil lalu.

## Rasa Pedas

Untuk yang memang mencari sensasi. Tingkat pedasnya kami jaga supaya rasa pisangnya masih terasa, bukan tenggelam oleh cabai.

## Paket Bundling

Gabungan beberapa varian dalam satu paket. Paling praktis untuk oleh-oleh atau untuk mencoba beberapa rasa sekaligus tanpa harus membeli banyak kemasan besar.

## Cara melihat stok

Setiap produk di katalog menampilkan sisa stoknya. Kalau varian yang kamu cari sedang kosong, biasanya kami isi ulang dalam beberapa hari.
TEKS,
],

[
    "judul"     => "Memilih paket bundling untuk oleh-oleh",
    "kategori"  => "panduan_belanja",
    "status"    => "diajukan",
    "penulis"   => $MANAGER,
    "ringkasan" => "Paket bundling mana yang cocok untuk oleh-oleh keluarga, rekan kerja, atau dibawa keluar kota.",
    "isi" => <<<TEKS
Keripik pisang adalah oleh-oleh yang aman: tahan lama, tidak mudah hancur kalau dikemas benar, dan hampir semua orang suka. Tinggal pilih paket yang pas.

## Untuk keluarga di rumah

Ambil paket yang isinya campuran manis dan gurih. Dua rasa itu paling luas diterima, dari anak kecil sampai orang tua.

## Untuk rekan kerja satu ruangan

Pilih paket dengan banyak kemasan kecil daripada sedikit kemasan besar. Lebih mudah dibagikan di meja, dan tiap orang bisa mengambil rasa yang dia suka.

## Untuk dibawa naik pesawat atau perjalanan jauh

Pastikan kemasannya belum dibuka. Masukkan ke bagian tengah koper, dikelilingi pakaian, supaya tidak tertekan barang keras. Keripik yang utuh saat berangkat biasanya tetap utuh saat sampai kalau dikemas begini.

## Kalau ingin menambah kesan

Beri tahu kami di catatan pesanan kalau keripiknya untuk hadiah. Kami akan mengemasnya lebih rapi dari biasanya.
TEKS,
],

/* ================================== DRAF ================================== */
[
    "judul"     => "Keripik pisang untuk yang sedang menjaga asupan gula",
    "kategori"  => "produk",
    "status"    => "draft",
    "penulis"   => $STAFF1,
    "ringkasan" => "Catatan awal soal varian mana yang lebih ringan gulanya. Masih perlu dilengkapi angka gizi sebelum diajukan.",
    "isi" => <<<TEKS
Belakangan makin banyak pembeli yang menanyakan varian mana yang paling ringan gulanya. Ini catatan awal saya, belum lengkap.

## Yang sudah pasti

Varian gurih tidak memakai tambahan gula sama sekali. Rasa manis yang terasa murni berasal dari pisangnya.

## Yang masih perlu dicek

- Angka gula pasti per sajian untuk tiap varian, perlu minta data dari bagian produksi
- Apakah boleh menuliskan klaim soal gizi di halaman publik, atau perlu izin edar dulu
- Perbandingan dengan camilan sejenis di pasaran

## Catatan

Belum saya ajukan karena tidak mau menulis angka yang belum pasti di halaman yang dibaca customer. Kalau ada yang punya data gizinya, tolong kabari saya.
TEKS,
],

/* ========================= KHUSUS TIM KANTOR (INTERNAL) ========================= */
[
    "judul"     => "SOP memproses antrean pesanan harian",
    "kategori"  => "operasional",
    "status"    => "internal",
    "penulis"   => $MANAGER,
    "ringkasan" => "Urutan kerja staff saat membuka panel antrean pesanan, dari pesanan baru sampai paket diserahkan ke kurir.",
    "isi" => <<<TEKS
Panduan ini untuk staff yang memegang panel antrean pesanan. Urutannya sengaja dibuat tetap supaya tidak ada pesanan yang terlewat.

## Urutan mengerjakan

1. Buka panel Antrian Pesanan. Daftar sudah diurutkan dari yang paling mendesak.
2. Dahulukan pesanan berstatus **menunggu verifikasi pembayaran**. Pembeli sedang menunggu kepastian di sisi mereka.
3. Lanjut ke pesanan **dikonfirmasi** yang belum mulai dikemas.
4. Terakhir, pesanan yang sudah **siap kirim** dan tinggal diserahkan ke kurir.

## Aturan yang tidak boleh dilanggar

- Jangan melompati status. Sistem memang menolak lompatan, tapi kebiasaan mengikuti urutan membuat riwayat pesanan tetap masuk akal saat ditelusuri.
- Setiap pesanan yang kamu proses otomatis tercatat atas namamu. Jangan memproses pesanan yang sedang dikerjakan rekan lain.
- Kalau ragu soal kondisi barang, tahan dulu dan tanyakan ke manager. Lebih baik telat sedikit daripada mengirim barang yang meragukan.

## Pesanan yang menggantung

Pesanan yang menunggu pembayaran lebih dari satu jam akan muncul di daftar perlu perhatian pada panel manager. Jangan dibatalkan sendiri tanpa konfirmasi, karena sebagian pembeli memang membayar agak lama.

## Akhir hari

Sebelum tutup, pastikan tidak ada pesanan yang tertinggal di status diproses. Kalau ada yang tidak sempat selesai, tulis catatan supaya rekan shift berikutnya tahu posisinya.
TEKS,
],

[
    "judul"     => "SOP verifikasi pembayaran transfer",
    "kategori"  => "operasional",
    "status"    => "internal",
    "penulis"   => $ADMIN,
    "ringkasan" => "Cara memeriksa pembayaran masuk sebelum menyahkan pesanan, termasuk hal-hal yang wajib dicurigai.",
    "isi" => <<<TEKS
Verifikasi pembayaran adalah satu-satunya tahap yang tidak boleh dikerjakan asal cepat. Sekali disahkan, stok keluar dan pesanan berjalan.

## Yang wajib dicocokkan

1. **Nominal** harus sama persis dengan total pesanan, termasuk ongkir.
2. **Kode referensi** yang diisi pembeli harus ada di mutasi rekening.
3. **Waktu transfer** masuk akal, yaitu setelah pesanan dibuat.

Kalau ketiganya cocok, sahkan. Kalau salah satu meleset, jangan disahkan dulu.

## Yang perlu dicurigai

- Nominal kurang sedikit dari total. Ini sering karena pembeli lupa ongkir, bukan karena curang, tapi tetap harus dikonfirmasi dulu.
- Bukti transfer berupa tangkapan layar yang tanggalnya tidak terbaca.
- Satu kode referensi dipakai untuk dua pesanan berbeda.

## Kalau ada yang tidak cocok

Jangan menolak pembayarannya secara sepihak. Hubungi pembelinya lebih dulu, karena sebagian besar kasus hanyalah salah ketik. Kalau setelah dihubungi tidak ada jawaban dalam satu hari kerja, laporkan ke manager.

## Catatan

Setiap tindakan verifikasi tercatat atas nama akunmu dan bisa dilihat admin. Ini bukan untuk mengawasi, tapi supaya kalau ada selisih pembukuan di akhir bulan, kita tahu harus bertanya ke siapa.
TEKS,
],

/* ============================== DIKEMBALIKAN ============================== */
[
    "judul"     => "Daftar kontak kurir langganan",
    "kategori"  => "operasional",
    "status"    => "ditolak",
    "penulis"   => $STAFF2,
    "catatan"   => "Isinya memuat nomor HP pribadi kurir. Tolong ganti dengan nomor layanan resmi masing-masing ekspedisi sebelum diajukan lagi.",
    "ringkasan" => "Kumpulan kontak kurir yang biasa mengambil paket dari gudang, lengkap dengan jam operasionalnya.",
    "isi" => <<<TEKS
Catatan kontak kurir yang biasa kami pakai untuk pengambilan paket harian.

## Jam pengambilan

Kurir biasanya datang antara pukul 14.00 dan 16.00. Paket yang belum rapi sebelum pukul 14.00 kemungkinan besar baru terkirim keesokan harinya.

## Kalau kurir tidak datang

Hubungi nomor layanan ekspedisi yang bersangkutan dan sebutkan alamat gudang. Jangan menjanjikan tanggal sampai ke pembeli sebelum paketnya benar-benar diambil.

## Catatan

Bagian daftar nomor kontak sudah saya hapus mengikuti catatan admin. Perlu dilengkapi ulang dengan nomor layanan resmi, bukan nomor pribadi.
TEKS,
],

];

/* ---------------------------------------------------- masukkan ke tabel */
$pesan    = [];
$dibuat   = 0;
$dilewati = 0;

$cekSlug = $pdo->prepare("SELECT id_pengetahuan FROM pengetahuan WHERE slug = ? LIMIT 1");

$simpan = $pdo->prepare(
    "INSERT INTO pengetahuan
        (judul, slug, ringkasan, isi, kategori, ikon, status, catatan_admin,
         dibuat_oleh, diputus_oleh, dilihat, waktu_diputus)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
);

foreach ($artikel as $a) {
    $slug = slug_pengetahuan($pdo, $a["judul"]);

    $cekSlug->execute([$slug]);
    if ($cekSlug->fetchColumn()) {
        $dilewati++;
        continue;
    }

    $sudahDiputus = in_array($a["status"], ["terbit", "internal", "ditolak"], true);

    $simpan->execute([
        $a["judul"],
        $slug,
        $a["ringkasan"],
        $a["isi"],
        $a["kategori"],
        ikon_kategori_pengetahuan($a["kategori"]),
        $a["status"],
        $a["catatan"] ?? null,
        $a["penulis"],
        $sudahDiputus ? $ADMIN : null,
        $a["status"] === "terbit" ? random_int(12, 340) : 0,
        $sudahDiputus ? date("Y-m-d H:i:s", strtotime("-" . random_int(1, 30) . " days")) : null,
    ]);

    $id = (int) $pdo->lastInsertId();
    catat_log_pengetahuan($pdo, $id, "draft", "Artikel contoh dibuat", (int) $a["penulis"]);

    if ($a["status"] !== "draft") {
        catat_log_pengetahuan($pdo, $id, $a["status"], $a["catatan"] ?? null, $sudahDiputus ? $ADMIN : (int) $a["penulis"]);
    }

    $dibuat++;
}

$pesan[] = "<b>$dibuat</b> artikel contoh dibuat.";
if ($dilewati > 0) {
    $pesan[] = "<b>$dilewati</b> artikel dilewati karena judulnya sudah ada di database.";
}

$rekap = $pdo->query(
    "SELECT status, COUNT(*) AS jumlah FROM pengetahuan GROUP BY status
     ORDER BY FIELD(status,'terbit','internal','diajukan','draft','ditolak')"
)->fetchAll();

$daftar = $pdo->query(
    "SELECT p.judul, p.status, p.kategori, u.nama_lengkap, u.role
     FROM pengetahuan p LEFT JOIN pengguna u ON u.id_pengguna = p.dibuat_oleh
     ORDER BY FIELD(p.status,'diajukan','draft','ditolak','terbit','internal'), p.judul"
)->fetchAll();

?><!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Pengetahuan Sangcok</title>
  <style>
    body { font-family: system-ui, "Segoe UI", sans-serif; background: #fdf7f3; margin: 0; padding: 40px 20px; color: #241a14; }
    .box { max-width: 860px; margin: auto; background: #fff; border-radius: 18px; padding: 32px; box-shadow: 0 18px 40px rgba(214,86,32,.12); }
    h1 { margin: 0 0 6px; font-size: 24px; }
    h2 { font-size: 16px; margin: 28px 0 10px; }
    p.sub { margin: 0 0 24px; color: #8b7566; line-height: 1.7; }
    li { margin-bottom: 6px; }
    table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 14px; }
    th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #f0e2d8; vertical-align: top; }
    th { background: #fff1e8; }
    code { background: #fff1e8; padding: 2px 6px; border-radius: 6px; }
    .tag { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .terbit { background: #dcfce7; color: #15803d; }
    .internal { background: #dbeafe; color: #1d4ed8; }
    .diajukan { background: #fef3c7; color: #b45309; }
    .draft { background: #f1f5f9; color: #475569; }
    .ditolak { background: #fee2e2; color: #b91c1c; }
    a.btn { display: inline-block; margin: 20px 8px 0 0; background: #f2622a; color: #fff; padding: 10px 20px; border-radius: 10px; text-decoration: none; }
    a.btn.abu { background: #fff1e8; color: #b3400f; }
  </style>
</head>
<body>
  <div class="box">
    <h1>Pusat pengetahuan siap dipakai</h1>
    <p class="sub">
      Artikel ditulis staff, manager, atau admin. Hanya admin yang bisa
      memutuskan sebuah artikel tayang untuk customer. Customer sendiri
      cuma membaca, tidak punya jalan untuk mengubah apa pun.
    </p>

    <ul>
      <?php foreach ($pesan as $p) : ?>
        <li><?= $p ?></li>
      <?php endforeach; ?>
    </ul>

    <h2>Rekap status</h2>
    <table>
      <tr><th>Status</th><th>Arti</th><th>Jumlah</th></tr>
      <?php foreach ($rekap as $r) : ?>
        <tr>
          <td><span class="tag <?= $r["status"] ?>"><?= $r["status"] ?></span></td>
          <td><?= htmlspecialchars(label_status_pengetahuan($r["status"])) ?></td>
          <td><?= $r["jumlah"] ?></td>
        </tr>
      <?php endforeach; ?>
    </table>

    <h2>Semua artikel</h2>
    <table>
      <tr><th>Judul</th><th>Kategori</th><th>Penulis</th><th>Status</th></tr>
      <?php foreach ($daftar as $d) : ?>
        <tr>
          <td><?= htmlspecialchars($d["judul"]) ?></td>
          <td><?= htmlspecialchars(label_kategori_pengetahuan($d["kategori"])) ?></td>
          <td>
            <?= htmlspecialchars($d["nama_lengkap"] ?? "-") ?>
            <div style="color:#8b7566;font-size:12px"><?= htmlspecialchars($d["role"] ?? "") ?></div>
          </td>
          <td><span class="tag <?= $d["status"] ?>"><?= $d["status"] ?></span></td>
        </tr>
      <?php endforeach; ?>
    </table>

    <p class="sub" style="margin-top:24px">
      Dua artikel sengaja dibiarkan berstatus <code>diajukan</code> supaya
      antrean keputusan di panel admin tidak kosong saat pertama kali dibuka.
    </p>

    <a class="btn" href="http://localhost:5173/pengetahuan">Lihat halaman customer</a>
    <a class="btn abu" href="http://localhost:5173/admin/pengetahuan">Buka panel admin</a>
    <a class="btn abu" href="seed_users.php">Kembali ke akun</a>
  </div>
</body>
</html>
