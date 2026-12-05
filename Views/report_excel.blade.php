<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <style>
        .title { font-size: 16px; font-weight: bold; text-align: center; }
        .header { background-color: #0F172A; color: #FFFFFF; font-weight: bold; text-align: center; }
        .cell-text { mso-number-format:"\@"; }
        .cell-center { text-align: center; }
    </style>
</head>
<body>
    <table>
        <tr>
            <td colspan="5" class="title">LAPORAN DATA Fptks</td>
        </tr>
        <tr>
            <td colspan="5" class="cell-center">Tanggal Export: {{ date('d M Y H:i') }}</td>
        </tr>
        <tr></tr>
        <thead>
            <tr class="header">
                <th>NO</th>
                <th>KODE</th>
                <th>NAMA</th>
                <th>KETERANGAN</th>
                <th>STATUS</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items ?? [] as $index => $item)
                <tr>
                    <td class="cell-center">{{ $index + 1 }}</td>
                    <td class="cell-text">{{ $item->code ?? '-' }}</td>
                    <td>{{ $item->name ?? '-' }}</td>
                    <td>{{ $item->description ?? '-' }}</td>
                    <td class="cell-center">{{ !empty($item->is_active) ? 'Aktif' : 'Non-Aktif' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>