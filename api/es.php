<?php
/**
 * ENDPOINT: /api/es.php   -  Sistem Pakar (Expert System)
 *
 * Lapisan paling atas. Mengumpulkan fakta dari SELURUH lapisan di bawahnya,
 * menjalankannya lewat aturan JIKA-MAKA yang ditulis pakar, lalu menarik
 * kesimpulan lengkap dengan alasan dan langkah penanganannya.
 *
 *   GET  ?action=diagnosa     -> runut maju atas fakta otomatis
 *   GET  ?action=fakta        -> seluruh fakta + dari lapisan mana asalnya
 *   GET  ?action=jelaskan     -> rantai penalaran satu kesimpulan
 *
 *   POST ?action=mulai        -> buka konsultasi terpandu (runut balik)
 *   POST ?action=jawab        -> jawab satu pertanyaan, dapat pertanyaan berikutnya
 *   GET  ?action=riwayat      -> konsultasi yang pernah dijalankan
 *
 *   GET  ?action=basis        -> lihat basis pengetahuan (gejala, diagnosa, aturan)
 *   POST ?action=aturan_simpan-> tambah atau ubah aturan      (admin)
 *   POST ?action=aturan_hapus -> hapus aturan                 (admin)
 *
 * Diagnosa dan konsultasi terbuka untuk staff ke atas, karena merekalah
 * yang menghadapi masalah sehari-hari. Mengubah basis pengetahuan dikunci
 * untuk admin, sebab itu menyangkut cara sistem berpikir.
 */

require __DIR__ . "/bootstrap.php";

$pdo  = db();
$saya = wajib_minimal("staff");

pastikan_tabel_es($pdo);

$action = strtolower(teks("action", "diagnosa"));

/* Rentang yang dipakai saat memanggil lapisan MIS dan DSS. */
$hariAnalisis = 30;
$dari   = teks("dari", date("Y-m-d", strtotime("-" . ($hariAnalisis - 1) . " day")));
$sampai = teks("sampai", date("Y-m-d"));
$jumlahHari = max(1, (int) ((strtotime($sampai) - strtotime($dari)) / 86400) + 1);

/*
 * Pengumpul fakta, pembaca basis pengetahuan, dan pembentuk kesimpulan
 * ada di api/lib/es.php, karena penyiap basis pengetahuan juga memakainya.
 */

/* ===================================================================
 *  1. DIAGNOSA OTOMATIS  (runut maju)
 * =================================================================== */
if ($action === "diagnosa" || $action === "fakta") {
    $basis = es_basis($pdo);

    if (!$basis["aturan"]) {
        gagal("Basis pengetahuan masih kosong. Buka api/seed_es.php untuk mengisinya.", 409);
    }

    $daftarFakta = es_kumpulkan_fakta($pdo, $dari, $sampai, $jumlahHari);

    // Fakta dilengkapi nama dan keterangan dari basis pengetahuan.
    $faktaKeluar = array_map(static function (array $f) use ($basis): array {
        $g = $basis["gejala"][$f["kode"]] ?? null;
        return array_merge($f, [
            "nama"          => $g["nama"] ?? $f["kode"],
            "keterangan"    => $g["keterangan"] ?? null,
            "lapisan_label" => ES_LAPISAN[$f["lapisan"]]["label"] ?? $f["lapisan"],
            "lapisan_ikon"  => ES_LAPISAN[$f["lapisan"]]["ikon"] ?? "•",
        ]);
    }, $daftarFakta);

    if ($action === "fakta") {
        $perLapisan = [];
        foreach ($faktaKeluar as $f) {
            $perLapisan[$f["lapisan"]][] = $f["kode"];
        }

        sukses([
            "periode" => ["dari" => $dari, "sampai" => $sampai, "hari" => $jumlahHari],
            "fakta"   => $faktaKeluar,
            "lapisan" => array_map(static fn(string $k): array => array_merge(
                ES_LAPISAN[$k],
                ["kode" => $k, "jumlah_gejala" => count($perLapisan[$k] ?? [])]
            ), array_keys(ES_LAPISAN)),
            "ringkasan" => [
                "gejala_diperiksa" => count($faktaKeluar),
                "gejala_terdeteksi" => count(array_filter($faktaKeluar, static fn($f) => $f["ada"])),
            ],
        ]);
    }

    // Peta kode -> cf, bentuk yang dimakan mesin inferensi.
    $peta = [];
    foreach ($daftarFakta as $f) {
        $peta[$f["kode"]] = $f["cf"];
    }

    $mentah = es_runut_maju($peta, $basis["aturan"]);

    $kesimpulan = [];
    foreach ($mentah as $kode => $hasil) {
        if ($hasil["cf"] < ES_AMBANG_TAMPIL || !isset($basis["diagnosa"][$kode])) {
            continue;
        }
        $kesimpulan[] = es_bentuk_kesimpulan(
            $basis["diagnosa"][$kode],
            $hasil["cf"],
            $hasil["jejak"],
            $basis["gejala"]
        );
    }

    // Urut berdasarkan kegawatan lebih dulu, baru keyakinan.
    $bobotTingkat = ["kritis" => 3, "perhatian" => 2, "info" => 1];
    usort($kesimpulan, static function (array $a, array $b) use ($bobotTingkat): int {
        $selisih = $bobotTingkat[$b["tingkat"]] <=> $bobotTingkat[$a["tingkat"]];
        return $selisih !== 0 ? $selisih : ($b["cf"] <=> $a["cf"]);
    });

    $hitung = ["kritis" => 0, "perhatian" => 0, "info" => 0];
    foreach ($kesimpulan as $k) {
        $hitung[$k["tingkat"]]++;
    }

    // Konsultasi otomatis ikut dicatat, supaya bisa ditengok lagi nanti.
    $pdo->prepare(
        "INSERT INTO es_konsultasi (jenis, fakta, hasil, cf_tertinggi, selesai, dibuat_oleh)
         VALUES ('otomatis', ?, ?, ?, 1, ?)"
    )->execute([
        json_encode($peta, JSON_UNESCAPED_UNICODE),
        json_encode(array_map(
            static fn($k) => ["kode" => $k["kode"], "cf" => $k["cf"]],
            $kesimpulan
        ), JSON_UNESCAPED_UNICODE),
        $kesimpulan ? $kesimpulan[0]["cf"] : 0,
        $saya["id"],
    ]);

    sukses([
        "periode"    => ["dari" => $dari, "sampai" => $sampai, "hari" => $jumlahHari],
        "metode"     => [
            "nama" => "Runut maju dengan faktor kepastian",
            "cara" => "Fakta dikumpulkan otomatis dari kelima lapisan, lalu dicocokkan "
                . "dengan aturan JIKA-MAKA yang ditulis pakar. Dua gejala yang menunjuk "
                . "kesimpulan sama saling menguatkan memakai rumus faktor kepastian MYCIN.",
        ],
        "fakta"      => $faktaKeluar,
        "kesimpulan" => $kesimpulan,
        "ringkasan"  => [
            "gejala_diperiksa"  => count($faktaKeluar),
            "gejala_terdeteksi" => count(array_filter($faktaKeluar, static fn($f) => $f["ada"])),
            "aturan_dipakai"    => count($basis["aturan"]),
            "kesimpulan"        => count($kesimpulan),
            "kritis"            => $hitung["kritis"],
            "perhatian"         => $hitung["perhatian"],
            "info"              => $hitung["info"],
            "keadaan_umum"      => $hitung["kritis"] > 0
                ? "perlu tindakan hari ini"
                : ($hitung["perhatian"] > 0 ? "perlu dipantau" : "terkendali"),
        ],
    ]);
}

/* ===================================================================
 *  2. KONSULTASI TERPANDU  (runut balik)
 * =================================================================== */
if ($action === "mulai") {
    wajib_method("POST");

    $tujuan = strtoupper(teks("tujuan"));
    $basis  = es_basis($pdo);

    if (!isset($basis["diagnosa"][$tujuan])) {
        gagal("Dugaan yang ingin diperiksa tidak dikenal.", 404);
    }

    $gejalaPertama = es_gejala_berikutnya($tujuan, $basis["aturan"], []);
    if ($gejalaPertama === null) {
        gagal("Dugaan ini belum punya aturan, jadi belum bisa dikonsultasikan.", 409);
    }

    $pdo->prepare(
        "INSERT INTO es_konsultasi (jenis, tujuan, fakta, selesai, dibuat_oleh)
         VALUES ('terpandu', ?, '{}', 0, ?)"
    )->execute([$tujuan, $saya["id"]]);

    $id = (int) $pdo->lastInsertId();
    $g = $basis["gejala"][$gejalaPertama];

    sukses([
        "id_konsultasi" => $id,
        "tujuan" => [
            "kode" => $tujuan,
            "nama" => $basis["diagnosa"][$tujuan]["nama"],
        ],
        "metode" => [
            "nama" => "Runut balik",
            "cara" => "Sistem berangkat dari satu dugaan, lalu hanya menanyakan gejala "
                . "yang paling menentukan. Pertanyaan berhenti begitu jawabannya sudah "
                . "cukup untuk menyimpulkan.",
        ],
        "pertanyaan" => [
            "kode"       => $g["kode"],
            "teks"       => $g["pertanyaan"] ?: $g["nama"],
            "keterangan" => $g["keterangan"],
        ],
        "selesai" => false,
    ], "Konsultasi dimulai.");
}

if ($action === "jawab") {
    wajib_method("POST");

    $id      = angka("id_konsultasi");
    $kode    = strtoupper(teks("kode_gejala"));
    $cfJawab = (float) input("cf", 1);

    if ($cfJawab < 0 || $cfJawab > 1) {
        gagal("Nilai keyakinan jawaban harus antara 0 dan 1.");
    }

    $stmt = $pdo->prepare("SELECT * FROM es_konsultasi WHERE id_konsultasi = ? LIMIT 1");
    $stmt->execute([$id]);
    $sesi = $stmt->fetch();

    if (!$sesi) {
        gagal("Konsultasi tidak ditemukan.", 404);
    }
    if ((int) $sesi["dibuat_oleh"] !== $saya["id"] && $saya["role"] !== "admin") {
        gagal("Konsultasi ini milik orang lain.", 403);
    }
    if ((int) $sesi["selesai"] === 1) {
        gagal("Konsultasi ini sudah selesai.");
    }

    $basis   = es_basis($pdo);
    $tujuan  = $sesi["tujuan"];
    $jawaban = json_decode($sesi["fakta"] ?: "{}", true) ?: [];

    if (!isset($basis["gejala"][$kode])) {
        gagal("Gejala tidak dikenal.", 404);
    }

    $jawaban[$kode] = $cfJawab;

    $nilai = es_nilai_dugaan($tujuan, $basis["aturan"], $jawaban);
    $berikutnya = es_gejala_berikutnya($tujuan, $basis["aturan"], $jawaban);

    /*
     * Berhenti bertanya kalau salah satu terpenuhi:
     *   - tidak ada gejala tersisa
     *   - keyakinan sudah sangat tinggi, pertanyaan tambahan tidak mengubah apa pun
     *   - bahkan jawaban "ya" untuk semua sisa pun tidak akan melewati ambang
     */
    $selesai = $berikutnya === null
        || $nilai["cf"] >= 0.9
        || $nilai["batas_atas"] < ES_AMBANG_TAMPIL;

    $kesimpulan = null;
    if ($selesai) {
        $kesimpulan = es_bentuk_kesimpulan(
            $basis["diagnosa"][$tujuan],
            $nilai["cf"],
            $nilai["jejak"],
            $basis["gejala"]
        );
        $kesimpulan["terbukti"] = $nilai["cf"] >= ES_AMBANG_TAMPIL;
        $kesimpulan["alasan_berhenti"] = $berikutnya === null
            ? "Semua gejala yang berkaitan sudah ditanyakan."
            : ($nilai["cf"] >= 0.9
                ? "Keyakinan sudah sangat tinggi, pertanyaan lanjutan tidak akan mengubah kesimpulan."
                : "Sisa gejala tidak cukup untuk menaikkan keyakinan sampai ambang, jadi pertanyaan dihentikan.");
    }

    $pdo->prepare(
        "UPDATE es_konsultasi SET fakta = ?, hasil = ?, cf_tertinggi = ?, selesai = ?
         WHERE id_konsultasi = ?"
    )->execute([
        json_encode($jawaban, JSON_UNESCAPED_UNICODE),
        $kesimpulan ? json_encode(["kode" => $tujuan, "cf" => $nilai["cf"]], JSON_UNESCAPED_UNICODE) : null,
        round($nilai["cf"], 3),
        $selesai ? 1 : 0,
        $id,
    ]);

    $keluar = [
        "id_konsultasi" => $id,
        "cf_sementara"  => round($nilai["cf"], 3),
        "batas_atas"    => round($nilai["batas_atas"], 3),
        "sudah_dijawab" => count($jawaban),
        "gejala_sisa"   => $nilai["gejala_sisa"],
        "selesai"       => $selesai,
        "kesimpulan"    => $kesimpulan,
    ];

    if (!$selesai) {
        $g = $basis["gejala"][$berikutnya];
        $keluar["pertanyaan"] = [
            "kode"       => $g["kode"],
            "teks"       => $g["pertanyaan"] ?: $g["nama"],
            "keterangan" => $g["keterangan"],
        ];
    }

    sukses($keluar);
}

/* ===================================================================
 *  3. PENJELASAN
 * =================================================================== */
if ($action === "jelaskan") {
    $kode  = strtoupper(teks("diagnosa"));
    $basis = es_basis($pdo);

    if (!isset($basis["diagnosa"][$kode])) {
        gagal("Diagnosa tidak dikenal.", 404);
    }

    $aturan = array_values(array_filter(
        $basis["aturan"],
        static fn($a) => $a["kode_diagnosa"] === $kode
    ));

    sukses([
        "diagnosa" => [
            "kode"       => $kode,
            "nama"       => $basis["diagnosa"][$kode]["nama"],
            "tingkat"    => $basis["diagnosa"][$kode]["tingkat"],
            "penjelasan" => $basis["diagnosa"][$kode]["penjelasan"],
            "saran"      => $basis["diagnosa"][$kode]["saran"],
        ],
        "aturan" => array_map(static function (array $a) use ($basis): array {
            $g = $basis["gejala"][$a["kode_gejala"]] ?? [];
            return [
                "kode_gejala" => $a["kode_gejala"],
                "gejala"      => $g["nama"] ?? $a["kode_gejala"],
                "lapisan"     => $g["lapisan"] ?? "-",
                "cf_pakar"    => (float) $a["cf_pakar"],
                "catatan"     => $a["catatan"],
                "bunyi"       => "JIKA " . ($g["nama"] ?? $a["kode_gejala"])
                    . " MAKA " . $basis["diagnosa"][$a["kode_diagnosa"]]["nama"]
                    . " (CF " . (float) $a["cf_pakar"] . ")",
            ];
        }, $aturan),
    ]);
}

/* ===================================================================
 *  4. RIWAYAT KONSULTASI
 * =================================================================== */
if ($action === "riwayat") {
    $stmt = $pdo->prepare(
        "SELECT k.*, u.nama_lengkap AS nama_pengguna, d.nama AS nama_tujuan
         FROM es_konsultasi k
         LEFT JOIN pengguna u    ON u.id_pengguna = k.dibuat_oleh
         LEFT JOIN es_diagnosa d ON d.kode = k.tujuan
         WHERE ? = 1 OR k.dibuat_oleh = ?
         ORDER BY k.waktu_dibuat DESC LIMIT 40"
    );
    $stmt->execute([$saya["role"] === "admin" ? 1 : 0, $saya["id"]]);

    sukses([
        "data" => array_map(static fn(array $k): array => [
            "id"           => (int) $k["id_konsultasi"],
            "jenis"        => $k["jenis"],
            "tujuan"       => $k["tujuan"],
            "nama_tujuan"  => $k["nama_tujuan"],
            "cf_tertinggi" => $k["cf_tertinggi"] !== null ? (float) $k["cf_tertinggi"] : null,
            "selesai"      => (bool) $k["selesai"],
            "hasil"        => $k["hasil"] ? json_decode($k["hasil"], true) : null,
            "oleh"         => $k["nama_pengguna"],
            "waktu"        => $k["waktu_dibuat"],
        ], $stmt->fetchAll()),
    ]);
}

/* ===================================================================
 *  5. BASIS PENGETAHUAN
 * =================================================================== */
if ($action === "basis") {
    $basis = es_basis($pdo);

    // Hitung berapa aturan menyentuh tiap gejala dan tiap diagnosa.
    $perGejala = [];
    $perDiagnosa = [];
    foreach ($basis["aturan"] as $a) {
        $perGejala[$a["kode_gejala"]] = ($perGejala[$a["kode_gejala"]] ?? 0) + 1;
        $perDiagnosa[$a["kode_diagnosa"]] = ($perDiagnosa[$a["kode_diagnosa"]] ?? 0) + 1;
    }

    sukses([
        "gejala" => array_values(array_map(static fn(array $g): array => [
            "kode"          => $g["kode"],
            "nama"          => $g["nama"],
            "pertanyaan"    => $g["pertanyaan"],
            "lapisan"       => $g["lapisan"],
            "lapisan_label" => ES_LAPISAN[$g["lapisan"]]["label"] ?? $g["lapisan"],
            "lapisan_ikon"  => ES_LAPISAN[$g["lapisan"]]["ikon"] ?? "•",
            "keterangan"    => $g["keterangan"],
            "dipakai"       => $perGejala[$g["kode"]] ?? 0,
        ], $basis["gejala"])),

        "diagnosa" => array_values(array_map(static fn(array $d): array => [
            "kode"       => $d["kode"],
            "nama"       => $d["nama"],
            "tingkat"    => $d["tingkat"],
            "penjelasan" => $d["penjelasan"],
            "saran"      => $d["saran"],
            "panduan"    => $d["slug_panduan"] ? [
                "slug" => $d["slug_panduan"], "judul" => $d["judul_panduan"],
            ] : null,
            "tautan_panel" => $d["tautan_panel"],
            "jumlah_aturan" => $perDiagnosa[$d["kode"]] ?? 0,
        ], $basis["diagnosa"])),

        "aturan" => array_map(static fn(array $a): array => [
            "id"            => (int) $a["id_aturan"],
            "kode_diagnosa" => $a["kode_diagnosa"],
            "kode_gejala"   => $a["kode_gejala"],
            "cf_pakar"      => (float) $a["cf_pakar"],
            "catatan"       => $a["catatan"],
        ], $basis["aturan"]),

        "lapisan" => array_map(
            static fn(string $k): array => array_merge(ES_LAPISAN[$k], ["kode" => $k]),
            array_keys(ES_LAPISAN)
        ),

        "saya" => [
            "role" => $saya["role"],
            // Hanya admin yang boleh mengubah cara sistem berpikir.
            "boleh_ubah_aturan" => $saya["role"] === "admin",
        ],
    ]);
}

if ($action === "aturan_simpan") {
    wajib_method("POST");
    wajib_role("admin");

    $diagnosa = strtoupper(teks("kode_diagnosa"));
    $gejala   = strtoupper(teks("kode_gejala"));
    $cf       = (float) input("cf_pakar", 0.6);
    $catatan  = teks("catatan");

    if ($cf <= 0 || $cf > 1) {
        gagal("Faktor kepastian pakar harus lebih dari 0 dan paling besar 1.");
    }

    $cekD = $pdo->prepare("SELECT nama FROM es_diagnosa WHERE kode = ?");
    $cekD->execute([$diagnosa]);
    $namaD = $cekD->fetchColumn();
    if (!$namaD) {
        gagal("Diagnosa $diagnosa tidak ada di basis pengetahuan.", 404);
    }

    $cekG = $pdo->prepare("SELECT nama FROM es_gejala WHERE kode = ?");
    $cekG->execute([$gejala]);
    $namaG = $cekG->fetchColumn();
    if (!$namaG) {
        gagal("Gejala $gejala tidak ada di basis pengetahuan.", 404);
    }

    $pdo->prepare(
        "INSERT INTO es_aturan (kode_diagnosa, kode_gejala, cf_pakar, catatan, diubah_oleh)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE cf_pakar = VALUES(cf_pakar), catatan = VALUES(catatan),
                                 diubah_oleh = VALUES(diubah_oleh)"
    )->execute([$diagnosa, $gejala, $cf, $catatan ?: null, $saya["id"]]);

    sukses(
        ["kode_diagnosa" => $diagnosa, "kode_gejala" => $gejala, "cf_pakar" => $cf],
        "Aturan tersimpan: JIKA $namaG MAKA $namaD (CF $cf)."
    );
}

if ($action === "aturan_hapus") {
    wajib_method("POST");
    wajib_role("admin");

    $id = angka("id");
    $stmt = $pdo->prepare("SELECT kode_diagnosa, kode_gejala FROM es_aturan WHERE id_aturan = ?");
    $stmt->execute([$id]);
    $a = $stmt->fetch();

    if (!$a) {
        gagal("Aturan tidak ditemukan.", 404);
    }

    $pdo->prepare("DELETE FROM es_aturan WHERE id_aturan = ?")->execute([$id]);

    sukses([], "Aturan " . $a["kode_gejala"] . " → " . $a["kode_diagnosa"] . " dihapus.");
}

gagal("Action tidak dikenal: $action", 404);
