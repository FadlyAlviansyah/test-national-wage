import ExcelJS from 'exceljs';

const exportButtons = document.querySelectorAll('[data-excel-export]');

function setStatus(message, isError = false) {
    const status = document.getElementById('spreadsheet-status');

    if (!status) {
        return;
    }

    status.textContent = message;
    status.classList.toggle('text-rose-700', isError);
    status.classList.toggle('text-slate-500', !isError);
}

function saveFile(buffer, filename, mimeType) {
    const url = URL.createObjectURL(new Blob([buffer], { type: mimeType }));
    const link = document.createElement('a');

    link.href = url;
    link.download = filename;
    document.body.append(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

function getColumnWidth(header, rows, index) {
    const longestValue = rows.reduce((longest, row) => {
        const value = row[index];
        return Math.max(longest, value === null || value === undefined ? 0 : String(value).length);
    }, 0);

    return Math.min(Math.max(header.length + 2, longestValue + 2, 12), 42);
}

async function exportSpreadsheet(button) {
    const format = button.dataset.format;
    const url = new URL(button.dataset.exportUrl, window.location.origin);
    url.searchParams.set('format', format);

    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });

    if (response.redirected && new URL(response.url).pathname.endsWith('/login')) {
        window.location.assign(response.url);
        return;
    }

    if (!response.ok) {
        throw new Error('Data spreadsheet gagal dimuat dari server.');
    }

    const data = await response.json();
    const workbook = new ExcelJS.Workbook();
    const worksheet = workbook.addWorksheet('Data UMP');

    worksheet.columns = data.headers.map((header, index) => ({
        header,
        key: `column${index}`,
        width: getColumnWidth(header, data.rows, index),
    }));
    worksheet.addRows(data.rows);

    if (data.headerColor) {
        const header = worksheet.getRow(1);
        header.font = { bold: true, color: { argb: 'FFFFFFFF' } };
        header.fill = {
            type: 'pattern',
            pattern: 'solid',
            fgColor: { argb: data.headerColor },
        };
    }

    if (format === 'csv') {
        const buffer = await workbook.csv.writeBuffer();
        saveFile(buffer, data.filename, 'text/csv;charset=utf-8');
        return;
    }

    const buffer = await workbook.xlsx.writeBuffer();
    saveFile(
        buffer,
        data.filename,
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    );
}

exportButtons.forEach((button) => {
    button.addEventListener('click', async () => {
        const originalText = button.innerHTML;
        button.disabled = true;
        setStatus('Menyiapkan file spreadsheet...');

        try {
            await exportSpreadsheet(button);
            setStatus('File spreadsheet berhasil dibuat.');
        } catch (error) {
            setStatus(error.message || 'Gagal membuat file spreadsheet.', true);
        } finally {
            button.disabled = false;
            button.innerHTML = originalText;
        }
    });
});

function normalizeHeading(value) {
    return String(value ?? '')
        .trim()
        .toLowerCase()
        .replace(/[\s-]+/g, '_');
}

function getCellValue(value) {
    if (value instanceof Date) {
        return value.toISOString();
    }

    if (value && typeof value === 'object') {
        if ('result' in value) {
            return value.result;
        }

        if (Array.isArray(value.richText)) {
            return value.richText.map((part) => part.text).join('');
        }

        if ('text' in value) {
            return value.text;
        }
    }

    return value ?? '';
}

async function readImportRows(file) {
    if (file.size > 5 * 1024 * 1024) {
        throw new Error('Ukuran file maksimal 5 MB.');
    }

    const extension = file.name.split('.').pop()?.toLowerCase();
    const workbook = new ExcelJS.Workbook();

    if (extension === 'csv') {
        await workbook.csv.load(await file.text());
    } else if (extension === 'xlsx') {
        await workbook.xlsx.load(await file.arrayBuffer());
    } else {
        throw new Error('Format file harus .xlsx atau .csv. Simpan file .xls sebagai .xlsx terlebih dahulu.');
    }

    const worksheet = workbook.worksheets[0];

    if (!worksheet) {
        throw new Error('File tidak memiliki lembar kerja yang dapat dibaca.');
    }

    const headerRow = worksheet.getRow(1);
    const columnCount = Math.max(headerRow.cellCount, worksheet.columnCount);
    const headings = Array.from({ length: columnCount }, (_, index) =>
        normalizeHeading(getCellValue(headerRow.getCell(index + 1).value)),
    );
    const requiredHeadings = ['tahun', 'nominal'];

    if (!requiredHeadings.every((heading) => headings.includes(heading))) {
        throw new Error('Header wajib berisi kolom tahun dan nominal.');
    }

    if (!headings.includes('kode_provinsi') && !headings.includes('nama_provinsi')) {
        throw new Error('Header wajib berisi kolom kode_provinsi atau nama_provinsi.');
    }

    const rows = [];

    for (let rowNumber = 2; rowNumber <= worksheet.rowCount; rowNumber += 1) {
        const row = worksheet.getRow(rowNumber);
        const record = { _excel_row: rowNumber };

        headings.forEach((heading, index) => {
            if (heading) {
                record[heading] = getCellValue(row.getCell(index + 1).value);
            }
        });

        rows.push(record);
    }

    if (rows.length === 0) {
        throw new Error('File tidak berisi baris data.');
    }

    return rows;
}

const importForm = document.getElementById('ump-import-form');

if (importForm) {
    importForm.addEventListener('submit', async (event) => {
        if (importForm.dataset.ready === 'true') {
            return;
        }

        event.preventDefault();
        const fileInput = importForm.querySelector('input[type="file"]');
        const file = fileInput.files[0];
        const submitButton = importForm.querySelector('button[type="submit"]');

        if (!file) {
            setStatus('Silakan pilih file Excel atau CSV terlebih dahulu.', true);
            return;
        }

        submitButton.disabled = true;
        setStatus('Membaca dan memvalidasi isi spreadsheet...');

        try {
            const rows = await readImportRows(file);
            importForm.querySelector('input[name="rows"]').value = JSON.stringify(rows);
            importForm.dataset.ready = 'true';
            importForm.requestSubmit(submitButton);
        } catch (error) {
            setStatus(error.message || 'Gagal membaca file spreadsheet.', true);
        } finally {
            if (importForm.dataset.ready !== 'true') {
                submitButton.disabled = false;
            }
        }
    });
}
