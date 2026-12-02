<?php

return [
    /*
    | Backup otomatis (perintah `sistem:backup`, terjadwal harian 02:30).
    | Hasilnya dua berkas per hari: dump database (.sql.gz) dan arsip berkas unggahan (.zip).
    | Folder ini PRIVAT (di dalam storage/app, bukan storage/app/public) dan berisi data pribadi — jangan pernah
    | dibuka ke web.
    */
    'folder' => storage_path('app/backups'),

    // Akar penyimpanan berkas aplikasi (disk `local`), dan sub-folder yang ikut diarsipkan.
    //   public          = logo, QRIS/rekening, banner
    //   bukti-transfer  = bukti transfer pembayaran (privat)
    'root' => storage_path('app'),
    'sertakan' => ['public', 'bukti-transfer'],

    // Berapa hari backup lokal disimpan sebelum dihapus otomatis.
    'simpan_hari' => (int) env('BACKUP_SIMPAN_HARI', 14),

    // Salinan di luar server (disarankan). Isi dengan nama disk di config/filesystems.php (mis. 's3', 'sftp').
    // Kosong = hanya simpan di server. Disk sftp/s3 butuh paket flysystem-nya (lihat doc/PELUNCURAN.md).
    'remote_disk' => env('BACKUP_REMOTE_DISK'),

    // Lokasi program mysqldump. Di Linux/hosting biasanya cukup 'mysqldump'. Di Windows (Laragon) isi path lengkap,
    // mis. C:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe
    'mysqldump' => env('BACKUP_MYSQLDUMP_PATH', 'mysqldump'),
];
