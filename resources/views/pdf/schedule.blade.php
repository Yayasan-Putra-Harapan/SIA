<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 10mm 12mm;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8pt;
            line-height: 1.35;
            color: #0F2D4A;
            margin: 0;
            padding: 0;
        }
        .kop-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #12618F;
            margin-bottom: 8px;
        }
        .kop-logo {
            width: 48px;
            vertical-align: middle;
            padding-bottom: 6px;
        }
        .kop-logo img {
            width: 42px;
            height: 42px;
            object-fit: contain;
        }
        .kop-text {
            vertical-align: middle;
            padding-bottom: 6px;
        }
        .kop-foundation {
            font-size: 7.5pt;
            font-weight: bold;
            color: #08A9E8;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .kop-title {
            font-size: 12pt;
            font-weight: bold;
            color: #12618F;
            margin-top: 1px;
        }
        .kop-sub {
            font-size: 8pt;
            color: #475569;
            margin-top: 2px;
        }
        .meta-bar {
            background-color: #F4FAFD;
            border: 1px solid #DDF4FF;
            padding: 5px 8px;
            margin-bottom: 8px;
            font-size: 7.8pt;
        }
        .matrix-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .matrix-table th {
            background-color: #12618F;
            color: #FFFFFF;
            font-size: 8.5pt;
            font-weight: bold;
            padding: 5px 4px;
            text-align: center;
            border: 1px solid #0F2D4A;
        }
        .matrix-table td {
            vertical-align: top;
            border: 1px solid #CBD5E1;
            padding: 5px;
            background-color: #FFFFFF;
        }
        .slot-card {
            background-color: #F4FAFD;
            border: 1px solid #BAE6FD;
            border-left: 3px solid #08A9E8;
            padding: 4px 5px;
            margin-bottom: 5px;
        }
        .slot-time {
            font-size: 7.2pt;
            font-weight: bold;
            color: #12618F;
        }
        .slot-subject {
            font-size: 8pt;
            font-weight: bold;
            color: #0F2D4A;
            margin-top: 2px;
        }
        .slot-meta {
            font-size: 7pt;
            color: #475569;
            margin-top: 2px;
        }
        .empty-day {
            text-align: center;
            color: #94A3B8;
            font-size: 7.5pt;
            padding: 16px 4px;
        }
        .footer {
            margin-top: 8px;
            font-size: 7pt;
            color: #64748B;
            text-align: right;
        }
    </style>
</head>
<body>
    <table class="kop-table">
        <tr>
            @if($logoDataUri)
                <td class="kop-logo">
                    <img src="{{ $logoDataUri }}" alt="Logo">
                </td>
            @endif
            <td class="kop-text">
                <div class="kop-foundation">Yayasan Pendidikan Putra Harapan Purwokerto</div>
                <div class="kop-title">{{ $title }}</div>
                <div class="kop-sub">{{ $subtitle }}</div>
            </td>
        </tr>
    </table>

    <div class="meta-bar">
        <strong>Cakupan:</strong> {{ $scopeLabel }} &nbsp;&bull;&nbsp;
        <strong>Hari Aktif:</strong> Senin – Sabtu &nbsp;&bull;&nbsp;
        <strong>Total Sesi:</strong> {{ count($schedules) }} sesi terjadwal
    </div>

    <table class="matrix-table">
        <thead>
            <tr>
                @foreach($days as $dayNum => $dayLabel)
                    <th style="width: 16.66%;">{{ $dayLabel }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            <tr>
                @foreach($days as $dayNum => $dayLabel)
                    @php
                        $dayItems = collect($schedules)->where('day_of_week', $dayNum)->values();
                    @endphp
                    <td>
                        @if($dayItems->isEmpty())
                            <div class="empty-day">Tidak ada jadwal</div>
                        @else
                            @foreach($dayItems as $item)
                                <div class="slot-card">
                                    <div class="slot-time">{{ $item['start_time'] }} – {{ $item['end_time'] }}</div>
                                    <div class="slot-subject">{{ $item['subject_name'] }}</div>
                                    <div class="slot-meta">
                                        @if($mode === 'siswa')
                                            Guru: {{ $item['teacher_name'] }}
                                        @elseif($mode === 'guru')
                                            Kelas: {{ $item['classroom_name'] }} ({{ $item['unit_code'] }})
                                        @else
                                            {{ $item['classroom_name'] }} • {{ $item['teacher_name'] }}
                                        @endif
                                        @if(!empty($item['room']))
                                            <br>Ruang: {{ $item['room'] }}
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        @endif
                    </td>
                @endforeach
            </tr>
        </tbody>
    </table>

    <div class="footer">
        Dicetak pada {{ now()->translatedFormat('d F Y H:i') }} WIB • Sistem Informasi Akademik &amp; Alumni YPH Purwokerto
    </div>
</body>
</html>
