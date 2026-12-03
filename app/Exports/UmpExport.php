<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Ump;

class UmpExport
{
    public function rows(): array
    {
        return Ump::with('provinsi')
            ->orderBy('tahun', 'desc')
            ->orderBy('provinsi_id')
            ->get()
            ->map(fn (Ump $ump): array => [
                $ump->provinsi->kode_provinsi ?? '',
                $ump->provinsi->nama_provinsi ?? '',
                $ump->tahun,
                $ump->nominal,
            ])
            ->all();
    }
}
