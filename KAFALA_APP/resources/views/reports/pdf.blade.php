<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 11px;
            color: #1f2937;
            direction: rtl;
            text-align: right;
        }
        .header {
            border-bottom: 1px solid #d1d5db;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }
        .org {
            font-size: 14px;
            font-weight: bold;
        }
        .title {
            font-size: 13px;
            margin-top: 4px;
        }
        .meta {
            font-size: 9px;
            color: #6b7280;
            margin-top: 4px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            border: 1px solid #d1d5db;
            padding: 6px 8px;
            text-align: right;
            vertical-align: middle;
        }
        th {
            background-color: #f3f4f6;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="org">{{ $orgName }}</div>
        <div class="title">{{ $title }}</div>
        <div class="meta">{{ $generatedAt }} — ({{ $rowCount }})</div>
    </div>

    <table>
        <thead>
            <tr>
                @foreach (array_reverse($headers) as $header)
                    <th>{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach (array_reverse($row) as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headers) }}" style="text-align: center;">-</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
