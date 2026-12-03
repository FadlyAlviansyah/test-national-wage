<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Ump;

class CustomDatasheetExport
{
    protected ?int $provinsiId;

    protected ?int $tahunDari;

    protected ?int $tahunSampai;

    public function __construct(?int $provinsiId = null, ?int $tahunDari = null, ?int $tahunSampai = null)
    {
        $this->provinsiId = $provinsiId;
        $this->tahunDari = $tahunDari;
        $this->tahunSampai = $tahunSampai;
    }

    public function rows(): array
    {
        $query = Ump::with('provinsi');

        if ($this->provinsiId) {
            $query->where('provinsi_id', $this->provinsiId);
        }

        if ($this->tahunDari) {
            $query->where('tahun', '>=', $this->tahunDari);
        }

        if ($this->tahunSampai) {
            $query->where('tahun', '<=', $this->tahunSampai);
        }

        return $query->orderBy('tahun', 'desc')
            ->orderBy('provinsi_id', 'asc')
            ->get()
            ->map(fn (Ump $ump): array => [
                'NW-'.$ump->id,
                $ump->provinsi->kode_provinsi ?? '-',
                $ump->provinsi->nama_provinsi ?? '-',
                (int) $ump->tahun,
                (float) $ump->nominal,
                'Resmi Terverifikasi',
                $ump->created_at ? $ump->created_at->format('Y-m-d') : date('Y-m-d'),
            ])
            ->all();
    }
}
