<?php

namespace App\Http\Controllers\Admin;

use App\Exports\UmpExport;
use App\Http\Controllers\Controller;
use App\Imports\UmpImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UmpSpreadsheetController extends Controller
{
    public function index()
    {
        return view('admin.ump-spreadsheet');
    }

    public function export(Request $request): JsonResponse
    {
        $format = strtolower((string) $request->query('format', 'xlsx'));

        if (! in_array($format, ['xlsx', 'csv'], true)) {
            $format = 'xlsx';
        }

        $timestamp = now()->format('Y-m-d_H-i-s');
        $filename = "data-ump_{$timestamp}.{$format}";

        return response()->json([
            'filename' => $filename,
            'headers' => ['kode_provinsi', 'nama_provinsi', 'tahun', 'nominal'],
            'rows' => (new UmpExport)->rows(),
        ]);
    }

    public function import(Request $request)
    {
        $validated = $request->validate([
            'rows' => ['required', 'json'],
        ], [
            'rows.required' => 'Silakan pilih file Excel (.xlsx) atau CSV terlebih dahulu.',
            'rows.json' => 'Data dari file harus berupa spreadsheet ExcelJS yang valid.',
        ]);

        $rows = json_decode($validated['rows'], true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($rows) || ! array_is_list($rows) || $rows === []) {
            throw ValidationException::withMessages([
                'rows' => 'File tidak berisi baris data yang dapat diimpor.',
            ]);
        }

        foreach ($rows as $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages([
                    'rows' => 'Format baris spreadsheet tidak valid.',
                ]);
            }
        }

        (new UmpImport)->import($rows);

        return redirect()
            ->route('admin.ump.spreadsheet')
            ->with('success', 'Data UMP berhasil diimport ke database.');
    }
}
