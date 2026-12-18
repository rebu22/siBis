<?php

// ============================================================
// File   : backend/app/Services/BackupService.php
// Peran  : Logika pembuatan, penyimpanan, dan pemangkasan backup.
// Alur   : Operasional backup harian.
// ============================================================

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

// pengatur cadangan database otomatis & pembersih file backup lama (NFR-24) //
// SQLite pake VACUUM INTO biar salinan aman walau ada data baru masuk //
class BackupService
{
    // fungsi create(): gunanya buat bikin file cadangan database terkompresi (.gz) sesuai driver yang aktif //
    public function create(): string
    {
        $driver = DB::connection()->getDriverName();

        $raw = match ($driver) {
            'sqlite' => $this->sqliteSnapshot(),
            default => throw new RuntimeException('Driver database '.$driver.' belum didukung backup otomatis.'),
        };

        $file = 'sibis-'.now()->format('Ymd-His').'-'.$driver.'.gz';

        Storage::disk(config('backup.disk'))->put($file, gzencode($raw, 9));

        return $file;
    }

    /** Hapus backup lebih tua dari retensi. Mengembalikan jumlah file terhapus. */
    public function prune(): int
    {
        $disk = Storage::disk(config('backup.disk'));
        $batas = now()->subDays((int) config('backup.retention_days'))->getTimestamp();
        $dihapus = 0;

        foreach ($disk->files() as $file) {
            if (! str_starts_with(basename($file), 'sibis-')) {
                continue;
            }

            if ($disk->lastModified($file) < $batas) {
                $disk->delete($file);
                $dihapus++;
            }
        }

        return $dihapus;
    }

    private function sqliteSnapshot(): string
    {
        $pdo = DB::connection()->getPdo();
        $tmp = tempnam(sys_get_temp_dir(), 'sibis-backup');

        if ($tmp === false) {
            throw new RuntimeException('Tidak bisa membuat berkas sementara untuk backup.');
        }

        // VACUUM INTO menolak berkas yang sudah ada.
        @unlink($tmp);

        try {
            $pdo->exec('VACUUM INTO '.$pdo->quote($tmp));
            $data = file_get_contents($tmp);
        } catch (Throwable $e) {
            throw new RuntimeException('Snapshot SQLite gagal: '.$e->getMessage());
        } finally {
            @unlink($tmp);
        }

        if ($data === false) {
            throw new RuntimeException('Snapshot SQLite tidak bisa dibaca.');
        }

        return $data;
    }
}
