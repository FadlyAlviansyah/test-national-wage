<?php

namespace App\Imports;

use App\Models\Provinsi;
use App\Models\Ump;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UmpImport
{
    public function import(array $rows): void
    {
        $errors = [];

        foreach ($rows as $index => $row) {
            $excelRow = $row['_excel_row'] ?? $index + 2;

            $kodeProvinsi = trim((string) ($row['kode_provinsi'] ?? ''));
            $namaProvinsi = trim((string) ($row['nama_provinsi'] ?? ''));
            $tahun = $row['tahun'] ?? null;
            $nominal = $row['nominal'] ?? null;

            if (
                $kodeProvinsi === '' &&
                $namaProvinsi === '' &&
                ($tahun === null || $tahun === '') &&
                ($nominal === null || $nominal === '')
            ) {
                continue;
            }

            if (is_string($nominal)) {
                $cleanedNominal = preg_replace('/[^\d.]/', '', str_replace(',', '', $nominal));
                if (substr_count($cleanedNominal, '.') > 1) {
                    $cleanedNominal = str_replace('.', '', $cleanedNominal);
                }
                $nominal = $cleanedNominal !== '' ? $cleanedNominal : $nominal;
            }

            $validator = Validator::make([
                'kode_provinsi' => $kodeProvinsi,
                'nama_provinsi' => $namaProvinsi,
                'tahun' => $tahun,
                'nominal' => $nominal,
            ], [
                'kode_provinsi' => ['nullable', 'string', 'max:10'],
                'nama_provinsi' => ['nullable', 'string', 'max:100'],
                'tahun' => ['required', 'integer', 'min:1990', 'max:2100'],
                'nominal' => ['required', 'numeric', 'min:0'],
            ], [
                'tahun.required' => "Baris {$excelRow}: kolom tahun wajib diisi.",
                'tahun.integer' => "Baris {$excelRow}: kolom tahun harus berupa angka bulat.",
                'tahun.min' => "Baris {$excelRow}: tahun minimal 1990.",
                'tahun.max' => "Baris {$excelRow}: tahun maksimal 2100.",
                'nominal.required' => "Baris {$excelRow}: kolom nominal wajib diisi.",
                'nominal.numeric' => "Baris {$excelRow}: kolom nominal harus berupa angka.",
                'nominal.min' => "Baris {$excelRow}: kolom nominal tidak boleh negatif.",
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $msg) {
                    $errors[] = $msg;
                }

                continue;
            }

            $provinsi = null;
            if ($kodeProvinsi !== '') {
                $provinsi = Provinsi::where('kode_provinsi', $kodeProvinsi)->first();
            }
            if (! $provinsi && $namaProvinsi !== '') {
                $provinsi = Provinsi::whereRaw('LOWER(nama_provinsi) = ?', [mb_strtolower($namaProvinsi)])->first();
            }

            if (! $provinsi) {
                $labelProvinsi = $kodeProvinsi !== '' ? $kodeProvinsi : $namaProvinsi;
                $errors[] = "Baris {$excelRow}: provinsi '{$labelProvinsi}' tidak ditemukan di database.";

                continue;
            }

            Ump::updateOrCreate(
                [
                    'provinsi_id' => $provinsi->id,
                    'tahun' => (int) $tahun,
                ],
                [
                    'nominal' => $nominal,
                ]
            );
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages([
                'import_errors' => $errors,
            ]);
        }
    }
}
