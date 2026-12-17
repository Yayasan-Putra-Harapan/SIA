<!DOCTYPE html>
<html lang="id">
@php
    $subjectCount = count($document['subjects'] ?? []);
    $isDense = $subjectCount >= 9 || !empty($document['template']['show_grade_description']) || count($document['extracurriculars'] ?? []) >= 3;
    $isVeryDense = $subjectCount >= 13;
    $pageMargin = $isVeryDense ? '6.5mm 9mm 7mm 9mm' : ($isDense ? '8mm 10mm 8.5mm 10mm' : '10mm 12mm 10mm 12mm');
    $bodyFontSize = $isVeryDense ? '7.2pt' : ($isDense ? '7.6pt' : '8.2pt');
    $tableFontSize = $isVeryDense ? '7pt' : ($isDense ? '7.4pt' : '7.8pt');
    $cellPad = $isVeryDense ? '1.8px 4px' : ($isDense ? '2.2px 4.5px' : '3px 5px');
    $sigHeight = $isVeryDense ? '28px' : ($isDense ? '34px' : '42px');
@endphp
<head>
    <meta charset="UTF-8">
    <title>Rapor {{ $document['student']['full_name'] }} - {{ $document['academic_period']['semester_name'] }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: {{ $pageMargin }};
        }

        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: {{ $bodyFontSize }};
            line-height: 1.25;
            color: #000000;
            margin: 0;
            padding: 0;
            background-color: #FFFFFF;
        }

        .avoid-break {
            page-break-inside: avoid;
        }

        .kop-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2px solid #000000;
            margin-bottom: 6px;
        }

        .kop-logo {
            width: 50px;
            vertical-align: middle;
            padding-bottom: 5px;
        }

        .kop-logo img {
            width: 44px;
            height: 44px;
            object-fit: contain;
        }

        .kop-text {
            text-align: center;
            vertical-align: middle;
            padding-bottom: 5px;
        }

        .kop-foundation {
            font-size: 8pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #000000;
            text-transform: uppercase;
        }

        .kop-school {
            font-size: 11.5pt;
            font-weight: bold;
            color: #000000;
            margin-top: 1px;
        }

        .kop-address {
            font-size: 7.4pt;
            color: #333333;
            margin-top: 1px;
        }

        .doc-title-box {
            text-align: center;
            margin: 5px 0 8px 0;
            padding: 4px 8px;
            background-color: #F3F4F6;
            border: 1px solid #000000;
            border-radius: 2px;
        }

        .doc-title {
            font-size: 10pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #000000;
            text-transform: uppercase;
            margin: 0;
        }

        .doc-subtitle {
            font-size: 7.6pt;
            color: #111111;
            margin-top: 1px;
        }

        .section-heading {
            font-size: 8.2pt;
            font-weight: bold;
            color: #000000;
            text-transform: uppercase;
            border-left: 3px solid #000000;
            padding-left: 6px;
            margin: 7px 0 4px 0;
        }

        .identity-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
            font-size: 7.8pt;
        }

        .identity-table td {
            padding: 2px 4px;
            vertical-align: top;
            border-bottom: 1px solid #D1D5DB;
        }

        .identity-label {
            width: 17%;
            color: #111111;
            font-weight: bold;
        }

        .identity-colon {
            width: 2%;
            color: #111111;
        }

        .identity-value {
            width: 31%;
            color: #000000;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
            font-size: {{ $tableFontSize }};
        }

        .data-table thead th {
            background-color: #F3F4F6;
            color: #000000;
            font-weight: bold;
            border: 1px solid #000000;
            padding: {{ $cellPad }};
            text-align: left;
        }

        .data-table tbody td {
            border: 1px solid #000000;
            padding: {{ $cellPad }};
            vertical-align: top;
            color: #000000;
        }

        .data-table tbody tr:nth-child(even) td {
            background-color: #FFFFFF;
        }

        .group-row td {
            background-color: #F3F4F6 !important;
            color: #000000;
            font-weight: bold;
            font-size: 7.6pt;
        }

        .text-center {
            text-align: center !important;
        }

        .muted {
            color: #4B5563;
            font-style: italic;
        }

        .summary-strip {
            width: 100%;
            border-collapse: collapse;
            font-size: 7.8pt;
            background-color: #F9FAFB;
            border: 1px solid #000000;
            margin-bottom: 6px;
        }

        .summary-strip td {
            padding: 3.5px 8px;
        }

        .two-col-layout {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 5px;
        }

        .two-col-layout > tbody > tr > td {
            vertical-align: top;
        }

        .box-panel {
            border: 1px solid #000000;
            background-color: #FFFFFF;
            padding: 5px 8px;
            margin-bottom: 6px;
            border-radius: 2px;
            font-size: 7.8pt;
        }

        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            font-size: 8pt;
            page-break-inside: avoid;
        }

        .signature-table td {
            width: 33.33%;
            vertical-align: top;
            text-align: center;
            padding: 2px 6px;
        }

        .signature-space {
            height: {{ $sigHeight }};
        }

        .signature-name {
            font-weight: bold;
            text-decoration: underline;
            color: #000000;
        }

        .badge-status {
            display: inline-block;
            padding: 1px 5px;
            border-radius: 2px;
            font-size: 7.2pt;
            font-weight: bold;
            border: 1px solid #000000;
            color: #000000;
            background-color: #FFFFFF;
        }

        .footer-line {
            margin-top: 8px;
            border-top: 1px solid #000000;
            padding-top: 3px;
            font-size: 7pt;
            color: #333333;
        }
    </style>
</head>
<body>
    @php
        $tpl = $document['template'];
        $stu = $document['student'];
        $period = $document['academic_period'];
        $meta = $document['meta'];
        $subjects = $document['subjects'];
        $summary = $document['academic_summary'];
        $extras = $document['extracurriculars'];
        $att = $document['attendance'];
        $notes = $document['notes'];
        $promotion = $document['promotion'];
        $groupedSubjects = collect($subjects)->groupBy('subject_group');
    @endphp

    {{-- KOP RAPOR --}}
    <table class="kop-table">
        <tr>
            <td class="kop-logo">
                @if(!empty($logoDataUri))
                    <img src="{{ $logoDataUri }}" alt="Logo Yayasan">
                @endif
            </td>
            <td class="kop-text">
                <div class="kop-foundation">{{ $tpl['foundation_name'] }}</div>
                <div class="kop-school">{{ $tpl['school_name'] }}</div>
                <div class="kop-address">
                    {{ $tpl['school_address'] }}
                    @if(!empty($tpl['school_phone']))
                        • Telp. {{ $tpl['school_phone'] }}
                    @endif
                </div>
            </td>
            <td style="width: 50px;"></td>
        </tr>
    </table>

    <div class="doc-title-box">
        <div class="doc-title">{{ $tpl['report_title'] }}</div>
        <div class="doc-subtitle">
            @if(!empty($tpl['subtitle']))
                {{ $tpl['subtitle'] }} •
            @endif
            Tahun Akademik {{ $period['academic_year_name'] }} • {{ $period['semester_name'] }}
        </div>
    </div>

    {{-- IDENTITAS PESERTA DIDIK --}}
    <div class="section-heading">Identitas Peserta Didik</div>
    <table class="identity-table">
        <tr>
            <td class="identity-label">Nama Lengkap</td>
            <td class="identity-colon">:</td>
            <td class="identity-value"><strong>{{ $stu['full_name'] }}</strong></td>
            <td class="identity-label">Nama Sekolah</td>
            <td class="identity-colon">:</td>
            <td class="identity-value">{{ $stu['school_name'] }}</td>
        </tr>
        <tr>
            <td class="identity-label">NIS @if($tpl['show_nisn']) / NISN @endif</td>
            <td class="identity-colon">:</td>
            <td class="identity-value">{{ $stu['nis'] }} @if($tpl['show_nisn']) / {{ $stu['nisn'] }} @endif</td>
            <td class="identity-label">Kelas</td>
            <td class="identity-colon">:</td>
            <td class="identity-value"><strong>{{ $stu['classroom_name'] }}</strong></td>
        </tr>
        @if($tpl['show_birth_info'] || $tpl['show_phase'])
            <tr>
                @if($tpl['show_birth_info'])
                    <td class="identity-label">Tempat, Tgl Lahir</td>
                    <td class="identity-colon">:</td>
                    <td class="identity-value">{{ $stu['birth_info'] }}</td>
                @else
                    <td class="identity-label"></td><td class="identity-colon"></td><td class="identity-value"></td>
                @endif
                @if($tpl['show_phase'])
                    <td class="identity-label">Fase / Tingkat</td>
                    <td class="identity-colon">:</td>
                    <td class="identity-value">{{ $stu['phase_label'] }}</td>
                @else
                    <td class="identity-label"></td><td class="identity-colon"></td><td class="identity-value"></td>
                @endif
            </tr>
        @endif
        <tr>
            @if($tpl['show_gender'])
                <td class="identity-label">Jenis Kelamin</td>
                <td class="identity-colon">:</td>
                <td class="identity-value">{{ $stu['gender_label'] }}</td>
            @else
                <td class="identity-label"></td><td class="identity-colon"></td><td class="identity-value"></td>
            @endif
            <td class="identity-label">Wali Kelas</td>
            <td class="identity-colon">:</td>
            <td class="identity-value">{{ $stu['homeroom_teacher_name'] }}</td>
        </tr>
        @if($tpl['show_student_address'])
            <tr>
                <td class="identity-label">Alamat Siswa</td>
                <td class="identity-colon">:</td>
                <td class="identity-value" colspan="4">{{ $stu['address'] }}</td>
            </tr>
        @endif
    </table>

    {{-- HASIL BELAJAR AKADEMIK --}}
    <div class="section-heading">Hasil Belajar Akademik</div>
    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 5%;">No.</th>
                <th style="width: {{ $tpl['show_grade_description'] ? '28%' : '54%' }};">Mata Pelajaran</th>
                <th class="text-center" style="width: 10%;">Nilai</th>
                <th class="text-center" style="width: 8%;">KKM</th>
                @if($tpl['show_predicate'])
                    <th class="text-center" style="width: 9%;">Predikat</th>
                @endif
                @if($tpl['show_grade_description'])
                    <th>Deskripsi Capaian Pembelajaran</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @if(count($subjects) === 0)
                <tr>
                    <td colspan="{{ 4 + ($tpl['show_predicate'] ? 1 : 0) + ($tpl['show_grade_description'] ? 1 : 0) }}" class="text-center muted">
                        Belum ada daftar mata pelajaran yang terdaftar pada kelas dan unit ini.
                    </td>
                </tr>
            @elseif($tpl['show_subject_groups'])
                @php $rowNo = 1; @endphp
                @foreach($groupedSubjects as $groupName => $items)
                    <tr class="group-row">
                        <td colspan="{{ 4 + ($tpl['show_predicate'] ? 1 : 0) + ($tpl['show_grade_description'] ? 1 : 0) }}">
                            {{ $groupName ?: 'Kelompok Mata Pelajaran' }}
                        </td>
                    </tr>
                    @foreach($items as $sub)
                        <tr>
                            <td class="text-center">{{ $rowNo++ }}</td>
                            <td><strong>{{ $sub['name'] }}</strong></td>
                            <td class="text-center">
                                @if($sub['final_score'] !== null)
                                    <strong>{{ number_format((float) $sub['final_score'], 2) }}</strong>
                                @else
                                    <span class="muted">Belum Diinput</span>
                                @endif
                            </td>
                            <td class="text-center">{{ number_format((float) $sub['kkm'], 2) }}</td>
                            @if($tpl['show_predicate'])
                                <td class="text-center">
                                    @if(!empty($sub['predicate_grade']))
                                        <span class="badge-status">{{ $sub['predicate_grade'] }}</span>
                                    @else
                                        <span class="muted">-</span>
                                    @endif
                                </td>
                            @endif
                            @if($tpl['show_grade_description'])
                                <td>{{ $sub['description'] ?: '-' }}</td>
                            @endif
                        </tr>
                    @endforeach
                @endforeach
            @else
                @foreach($subjects as $idx => $sub)
                    <tr>
                        <td class="text-center">{{ $idx + 1 }}</td>
                        <td><strong>{{ $sub['name'] }}</strong></td>
                        <td class="text-center">
                            @if($sub['final_score'] !== null)
                                <strong>{{ number_format((float) $sub['final_score'], 2) }}</strong>
                            @else
                                <span class="muted">Belum Diinput</span>
                            @endif
                        </td>
                        <td class="text-center">{{ number_format((float) $sub['kkm'], 2) }}</td>
                        @if($tpl['show_predicate'])
                            <td class="text-center">
                                @if(!empty($sub['predicate_grade']))
                                    <span class="badge-status">{{ $sub['predicate_grade'] }}</span>
                                @else
                                    <span class="muted">-</span>
                                @endif
                            </td>
                        @endif
                        @if($tpl['show_grade_description'])
                            <td>{{ $sub['description'] ?: '-' }}</td>
                        @endif
                    </tr>
                @endforeach
            @endif
        </tbody>
    </table>

    <table class="summary-strip">
        <tr>
            <td>
                <strong>Ringkasan Akademik:</strong>
                {{ $summary['graded_subjects'] }}/{{ $summary['total_subjects'] }} mapel dinilai
                • {{ $summary['passed_count'] }} mapel tuntas KKM
            </td>
            <td style="text-align: right;">
                <strong>Rata-rata Nilai:</strong>
                {{ $summary['average_score'] !== null ? number_format((float) $summary['average_score'], 2) : 'Belum Tersedia' }}
            </td>
        </tr>
    </table>

    {{-- EKSTRAKURIKULER & KEHADIRAN BERDAMPINGAN --}}
    @if($tpl['show_extracurricular'] || $tpl['show_attendance'])
        <table class="two-col-layout">
            <tr>
                @if($tpl['show_extracurricular'])
                    <td style="width: {{ $tpl['show_attendance'] ? '62%' : '100%' }}; padding-right: {{ $tpl['show_attendance'] ? '8px' : '0' }};">
                        <div class="section-heading">Kegiatan Ekstrakurikuler</div>
                        <table class="data-table" style="margin-bottom: 4px;">
                            <thead>
                                <tr>
                                    <th class="text-center" style="width: 8%;">No</th>
                                    <th style="width: 28%;">Kegiatan</th>
                                    <th class="text-center" style="width: 18%;">Predikat</th>
                                    <th>Keterangan &amp; Pembina</th>
                                </tr>
                            </thead>
                            <tbody>
                                @if(count($extras) === 0)
                                    <tr>
                                        <td colspan="4" class="text-center muted">Belum ada ekstrakurikuler yang diikuti.</td>
                                    </tr>
                                @else
                                    @foreach($extras as $idx => $ext)
                                        <tr>
                                            <td class="text-center">{{ $idx + 1 }}</td>
                                            <td><strong>{{ $ext['name'] }}</strong></td>
                                            <td class="text-center">{{ $ext['predicate'] }}</td>
                                            <td>
                                                {{ $ext['description'] !== '-' ? $ext['description'] : $ext['participation_note'] }}
                                                <span style="color:#333333;">({{ $ext['coach_name'] }})</span>
                                            </td>
                                        </tr>
                                    @endforeach
                                @endif
                            </tbody>
                        </table>
                    </td>
                @endif

                @if($tpl['show_attendance'])
                    <td style="width: {{ $tpl['show_extracurricular'] ? '38%' : '100%' }};">
                        <div class="section-heading">Rekapitulasi Kehadiran</div>
                        @if(!$att['has_data'])
                            <div class="box-panel muted">Data absensi semester ini belum tersedia.</div>
                        @else
                            <table class="data-table" style="margin-bottom: 4px;">
                                <thead>
                                    <tr>
                                        <th>Keterangan</th>
                                        <th class="text-center" style="width: 34%;">Jumlah</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr><td>Sakit</td><td class="text-center">{{ $att['sakit_count'] }} hari</td></tr>
                                    <tr><td>Izin</td><td class="text-center">{{ $att['izin_count'] }} hari</td></tr>
                                    <tr><td>Tanpa Keterangan (Alpa)</td><td class="text-center">{{ $att['alpa_count'] }} hari</td></tr>
                                    <tr>
                                        <td><strong>Total Hadir</strong> ({{ $att['valid_days_count'] }} hr efektif)</td>
                                        <td class="text-center"><strong>{{ $att['hadir_count'] }} ({{ $att['attendance_percentage'] ?? '-' }}%)</strong></td>
                                    </tr>
                                </tbody>
                            </table>
                        @endif
                    </td>
                @endif
            </tr>
        </table>
    @endif

    {{-- CATATAN WALI KELAS & KEPUTUSAN --}}
    @if($tpl['show_homeroom_notes'])
        <div class="section-heading">Catatan Wali Kelas</div>
        <div class="box-panel">
            @if(!empty($notes['homeroom_notes']))
                <div>{{ $notes['homeroom_notes'] }}</div>
            @else
                <div class="muted">Belum diisi oleh wali kelas.</div>
            @endif
            @if(!empty($notes['homeroom_recommendation']))
                <div style="margin-top: 3px;"><strong>Saran / Arahan:</strong> {{ $notes['homeroom_recommendation'] }}</div>
            @endif
            @if(!empty($notes['other_notes']))
                <div style="margin-top: 2px;"><strong>Catatan Lain:</strong> {{ $notes['other_notes'] }}</div>
            @endif
        </div>
    @endif

    @if($tpl['show_promotion_decision'])
        <div class="box-panel" style="background-color: #F9FAFB; padding: 4px 8px;">
            <strong>Keputusan Sekolah:</strong>
            @if(($promotion['status'] ?? 'belum_ditetapkan') === 'belum_ditetapkan')
                <span class="muted">Belum ditetapkan oleh pihak sekolah yang berwenang.</span>
            @else
                {{ $promotion['status_label'] }}
                @if(!empty($promotion['note']))
                    — {{ $promotion['note'] }}
                @endif
            @endif
        </div>
    @endif

    {{-- PENGESAHAN RAPOR (3 KOLOM RINGKAS DALAM 1 HALAMAN) --}}
    <table class="signature-table">
        <tr>
            @if($tpl['show_parent_signature'])
                <td>
                    <div>Mengetahui,</div>
                    <div>Orang Tua / Wali</div>
                    <div class="signature-space"></div>
                    <div class="signature-name">
                        {{ !empty($stu['guardian_name']) ? $stu['guardian_name'] : '..............................' }}
                    </div>
                </td>
            @else
                <td></td>
            @endif
            <td>
                <div>&nbsp;</div>
                <div>Wali Kelas {{ $stu['classroom_name'] }}</div>
                <div class="signature-space"></div>
                <div class="signature-name">{{ $stu['homeroom_teacher_name'] }}</div>
            </td>
            <td>
                <div>{{ $tpl['issue_place'] }}, {{ $tpl['issue_date'] }}</div>
                <div>Kepala Sekolah</div>
                <div class="signature-space"></div>
                <div class="signature-name">{{ $tpl['principal_name'] }}</div>
                @if(!empty($tpl['principal_nip']))
                    <div style="font-size: 7.2pt; color: #333333;">NIP. {{ $tpl['principal_nip'] }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="footer-line" style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="text-align: left;">
                {{ $tpl['school_name'] }} • {{ $period['academic_year_name'] }} ({{ $period['semester_name'] }})
            </td>
            <td style="text-align: center;">
                Status: {{ $meta['status_label'] }} (Versi {{ $meta['version'] }})
            </td>
            <td style="text-align: right;">
                Halaman 1 dari 1
            </td>
        </tr>
    </table>
</body>
</html>
