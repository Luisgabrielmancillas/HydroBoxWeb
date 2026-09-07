<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historial - {{ $projectName }}</title>

    <style>
        @page {
            margin: 22px 24px 34px 24px;
        }

        * {
            box-sizing: border-box;
            font-family: DejaVu Sans, sans-serif;
        }

        body {
            margin: 0;
            font-size: 10.5px;
            color: #0f172a;
            background: #ffffff;
        }

        .page {
            width: 100%;
        }

        .muted {
            color: #64748b;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .font-bold {
            font-weight: bold;
        }

        .brand-color {
            color: #0f766e;
        }

        .soft-line {
            border-top: 1px solid #e2e8f0;
        }

        /* ===== HEADER ===== */
        .report-header {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        .report-header td {
            vertical-align: top;
        }

        .header-left {
            width: 72%;
        }

        .header-right {
            width: 28%;
            text-align: right;
        }

        .brand-box {
            width: 100%;
            border-collapse: collapse;
        }

        .brand-logo-cell {
            width: 62px;
            vertical-align: top;
        }

        .brand-logo-wrap {
            width: 54px;
            height: 54px;
            border-radius: 14px;
            background: #ecfeff;
            border: 1px solid #bae6fd;
            text-align: center;
            vertical-align: middle;
            padding-top: 4px;
        }

        .brand-logo {
            max-width: 44px;
            max-height: 44px;
        }

        .brand-text-cell {
            padding-left: 10px;
            vertical-align: middle;
        }

        .eyebrow {
            font-size: 8px;
            letter-spacing: 1.4px;
            text-transform: uppercase;
            color: #0f766e;
            font-weight: bold;
            margin: 0 0 3px 0;
        }

        .project-title {
            font-size: 20px;
            line-height: 1.1;
            font-weight: bold;
            color: #0f172a;
            margin: 0;
        }

        .project-sub {
            font-size: 9.5px;
            color: #64748b;
            margin: 4px 0 0 0;
        }

        .qr-card {
            display: inline-block;
            padding: 6px;
            border: 1px solid #dbeafe;
            border-radius: 12px;
            background: #f8fafc;
            text-align: center;
        }

        .qr-img {
            height: 66px;
            display: block;
        }

        .qr-label {
            margin-top: 3px;
            font-size: 7px;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: .7px;
        }

        /* ===== HERO SUMMARY ===== */
        .hero {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            border-radius: 16px;
            overflow: hidden;
        }

        .hero-main {
            width: 64%;
            padding: 14px;
            background: #f0fdfa;
            border: 1px solid #99f6e4;
            border-right: none;
            vertical-align: top;
        }

        .hero-side {
            width: 36%;
            padding: 14px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .hero-title {
            font-size: 15px;
            font-weight: bold;
            margin: 0 0 5px 0;
            color: #0f172a;
        }

        .hero-text {
            font-size: 9.5px;
            line-height: 1.45;
            color: #475569;
            margin: 0;
        }

        .status-pill {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 999px;
            background: #ccfbf1;
            border: 1px solid #5eead4;
            color: #0f766e;
            font-size: 8.5px;
            font-weight: bold;
            margin-bottom: 6px;
        }

        .generated-label {
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #94a3b8;
            font-weight: bold;
            margin: 0 0 3px 0;
        }

        .generated-value {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
            margin: 0;
        }

        /* ===== SECTION ===== */
        .section {
            margin-top: 12px;
        }

        .section-head {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 7px;
        }

        .section-head td {
            vertical-align: bottom;
        }

        .section-title {
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
            margin: 0;
        }

        .section-caption {
            font-size: 8.5px;
            color: #64748b;
            margin: 2px 0 0 0;
        }

        .section-tag {
            display: inline-block;
            padding: 3px 7px;
            border-radius: 999px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #2563eb;
            font-size: 8px;
            font-weight: bold;
        }

        /* ===== FILTER CARDS ===== */
        .filters-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px;
            margin-left: -6px;
            margin-right: -6px;
        }

        .filter-card {
            width: 25%;
            padding: 9px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #ffffff;
            vertical-align: top;
        }

        .filter-label {
            font-size: 7.8px;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: #94a3b8;
            font-weight: bold;
            margin: 0 0 4px 0;
        }

        .filter-value {
            font-size: 10px;
            color: #0f172a;
            font-weight: bold;
            margin: 0;
            line-height: 1.25;
        }

        /* ===== CHART ===== */
        .chart-card {
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            background: #ffffff;
            padding: 12px;
        }

        .chart-meta {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .chart-meta td {
            vertical-align: top;
        }

        .chart-title {
            font-size: 11.5px;
            font-weight: bold;
            margin: 0;
            color: #0f172a;
        }

        .chart-sub {
            font-size: 8.5px;
            color: #64748b;
            margin: 2px 0 0 0;
        }

        .bar-chart {
            width: 100%;
            height: 182px;
            display: table;
            table-layout: fixed;
            margin-top: 6px;
            border-collapse: separate;
            border-spacing: 6px 0;
        }

        .bar-column {
            display: table-cell;
            vertical-align: bottom;
            text-align: center;
        }

        .bar-frame {
            height: 128px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            border-radius: 10px;
            padding: 5px;
            position: relative;
            overflow: hidden;
        }

        .bar-baseline {
            position: absolute;
            left: 5px;
            right: 5px;
            bottom: 5px;
            height: 1px;
            background: #cbd5e1;
        }

        .bar-rect {
            width: 58%;
            position: absolute;
            left: 50%;
            transform: translateX(-50%);
            bottom: 6px;
            border-radius: 6px 6px 0 0;
        }

        .bar-value {
            margin-top: 5px;
            font-size: 8.5px;
            font-weight: bold;
            color: #0f172a;
        }

        .bar-label {
            margin-top: 2px;
            font-size: 7.4px;
            color: #64748b;
            line-height: 1.1;
        }

        .empty-box {
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            background: #f8fafc;
            padding: 18px;
            font-size: 9.5px;
            color: #64748b;
            text-align: center;
        }

        /* ===== TABLE ===== */
        .table-wrap {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
        }

        .data-table thead {
            display: table-header-group;
        }

        .data-table tr {
            page-break-inside: avoid;
        }

        .data-table th {
            background: #f1f5f9;
            color: #475569;
            font-size: 7.6px;
            text-transform: uppercase;
            letter-spacing: .5px;
            font-weight: bold;
            border-bottom: 1px solid #dbe3ef;
            padding: 6px 5px;
            text-align: center;
        }

        .data-table td {
            font-size: 8.1px;
            color: #334155;
            padding: 5px 5px;
            border-bottom: 1px solid #edf2f7;
            text-align: center;
        }

        .data-table tbody tr:nth-child(even) td {
            background: #f8fafc;
        }

        .data-table tbody tr:last-child td {
            border-bottom: none;
        }

        .index-cell {
            font-weight: bold;
            color: #0f172a !important;
        }

        .date-cell {
            text-align: left !important;
            white-space: nowrap;
            font-weight: bold;
            color: #0f172a !important;
        }

        .unit-muted {
            color: #94a3b8;
            font-size: 7px;
        }

        /* ===== FOOTER ===== */
        .footer {
            position: fixed;
            left: 24px;
            right: 24px;
            bottom: 12px;
            border-top: 1px solid #e2e8f0;
            padding-top: 6px;
            font-size: 7.5px;
            color: #94a3b8;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
        }

        .footer-table td {
            vertical-align: middle;
        }
    </style>
</head>

<body>
@php
    $labels = $chartData['labels'] ?? [];
    $series = $chartData['series'] ?? [];
    $hasData = $chartData['hasData'] ?? false;

    $fmt = function ($value, $decimals = 2) {
        if ($value === null || $value === '') {
            return '—';
        }

        return number_format((float) $value, $decimals);
    };

    if (!function_exists('hb_sensor_color')) {
        function hb_sensor_color(string $label): string {
            $key = mb_strtolower(trim($label), 'UTF-8');

            switch ($key) {
                case 'humedad':
                    return '#0ea5e9';
                case 'temp. ambiente':
                case 'temperatura ambiente':
                case 'temperatura del aire':
                    return '#f59e0b';
                case 'ph':
                case 'pH':
                    return '#6366f1';
                case 'orp':
                case 'redox':
                    return '#10b981';
                case 'temp. agua':
                case 'temperatura del agua':
                    return '#ec4899';
                case 'ultrasónico':
                case 'ultrasonico':
                case 'nivel ultrasónico':
                    return '#ef4444';
                default:
                    return '#2563eb';
            }
        }
    }
@endphp

<div class="page">

    {{-- HEADER --}}
    <table class="report-header">
        <tr>
            <td class="header-left">
                <table class="brand-box">
                    <tr>
                        <td class="brand-logo-cell">
                            <div class="brand-logo-wrap">
                                @if(file_exists(public_path('images/logo.png')))
                                    <img src="{{ public_path('images/logo.png') }}" class="brand-logo" alt="Logo">
                                @endif
                            </div>
                        </td>

                        <td class="brand-text-cell">
                            <p class="eyebrow">HydroBox · Reporte técnico</p>
                            <p class="project-title">{{ $projectName }}</p>
                            <p class="project-sub">
                                Historial de sensores del sistema hidropónico
                            </p>
                        </td>
                    </tr>
                </table>
            </td>

            <td class="header-right">
                <div class="qr-card">
                    @if(file_exists(public_path('images/qr.png')))
                        <img src="{{ public_path('images/qr.png') }}" class="qr-img" alt="QR HydroBox">
                    @endif
                    <div class="qr-label">Código QR</div>
                </div>
            </td>
        </tr>
    </table>

    {{-- HERO --}}
    <table class="hero">
        <tr>
            <td class="hero-main">
                <span class="status-pill">Reporte histórico generado</span>
                <p class="hero-title">Análisis de mediciones registradas</p>
                <p class="hero-text">
                    Este documento concentra los filtros aplicados, el promedio de sensores y el detalle de mediciones
                    almacenadas en el sistema. Su objetivo es facilitar la revisión del comportamiento del cultivo y
                    respaldar la toma de decisiones sobre las condiciones del sistema hidropónico.
                </p>
            </td>

            <td class="hero-side">
                <p class="generated-label">Fecha de generación</p>
                <p class="generated-value">{{ $generatedAt->format('d/m/Y H:i') }}</p>

                <div style="height: 10px;"></div>

                <p class="generated-label">Hortaliza consultada</p>
                <p class="generated-value brand-color">{{ $cropLabel }}</p>
            </td>
        </tr>
    </table>

    {{-- FILTROS --}}
    <div class="section">
        <table class="section-head">
            <tr>
                <td>
                    <p class="section-title">Filtros utilizados</p>
                    <p class="section-caption">
                        Parámetros usados para generar el reporte PDF.
                    </p>
                </td>
                <td class="text-right">
                    <span class="section-tag">Configuración del reporte</span>
                </td>
            </tr>
        </table>

        <table class="filters-grid">
            <tr>
                <td class="filter-card">
                    <p class="filter-label">Hortaliza</p>
                    <p class="filter-value">{{ $cropLabel }}</p>
                </td>

                <td class="filter-card">
                    <p class="filter-label">Sensor gráfica</p>
                    <p class="filter-value">{{ $sensorLabel }}</p>
                </td>

                <td class="filter-card">
                    <p class="filter-label">Rango gráfica</p>
                    <p class="filter-value">{{ $rangeLabel }}</p>
                </td>

                <td class="filter-card">
                    <p class="filter-label">Rango tabla</p>
                    <p class="filter-value">{{ $tableRangeLabel }}</p>
                </td>
            </tr>
        </table>
    </div>

    {{-- RESUMEN GRÁFICO --}}
    <div class="section">
        <table class="section-head">
            <tr>
                <td>
                    <p class="section-title">Promedio de sensores</p>
                    <p class="section-caption">
                        Representación visual de los promedios calculados con los filtros seleccionados.
                    </p>
                </td>
                <td class="text-right">
                    <span class="section-tag">Resumen gráfico</span>
                </td>
            </tr>
        </table>

        <div class="chart-card">
            <table class="chart-meta">
                <tr>
                    <td>
                        <p class="chart-title">Comparativa de valores promedio</p>
                        <p class="chart-sub">
                            Cada barra representa el promedio del sensor correspondiente.
                        </p>
                    </td>
                    <td class="text-right">
                        <p class="chart-sub">
                            Sensor: <b>{{ $sensorLabel }}</b><br>
                            Rango: <b>{{ $rangeLabel }}</b>
                        </p>
                    </td>
                </tr>
            </table>

            @if(!$hasData || empty($labels) || empty($series))
                <div class="empty-box">
                    No se encontraron datos para las gráficas con los filtros seleccionados.
                </div>
            @else
                @php
                    $maxVal = max($series);

                    if ($maxVal <= 0) {
                        $maxVal = 1;
                    }
                @endphp

                <div class="bar-chart">
                    @foreach($labels as $i => $label)
                        @php
                            $value = $series[$i] ?? null;
                            $height = $value === null || $value <= 0 ? 0 : ($value / $maxVal) * 100;
                            $height = $value === null || $value <= 0 ? 0 : max(7, $height);
                            $color = hb_sensor_color($label);
                        @endphp

                        <div class="bar-column">
                            <div class="bar-frame">
                                <div class="bar-baseline"></div>
                                <div class="bar-rect"
                                     style="height: {{ $height }}%; background: {{ $color }};">
                                </div>
                            </div>

                            <div class="bar-value">{{ $value === null ? '—' : number_format((float) $value, 2) }}</div>
                            <div class="bar-label">{{ $label }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- TABLA --}}
    <div class="section">
        <table class="section-head">
            <tr>
                <td>
                    <p class="section-title">Detalle de mediciones</p>
                    <p class="section-caption">
                        Registros históricos correspondientes al rango seleccionado para la tabla.
                    </p>
                </td>
                <td class="text-right">
                    <span class="section-tag">Tabla de datos</span>
                </td>
            </tr>
        </table>

        @if($tableItems->isEmpty())
            <div class="empty-box">
                No se encontraron registros con los filtros seleccionados.
            </div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Fecha</th>
                            <th>Humedad<br><span class="unit-muted">%</span></th>
                            <th>Temp. aire<br><span class="unit-muted">°C</span></th>
                            <th>Temp. agua<br><span class="unit-muted">°C</span></th>
                            <th>pH</th>
                            <th>ORP<br><span class="unit-muted">mV</span></th>
                            <th>Ultrasónico<br><span class="unit-muted">cm</span></th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($tableItems as $idx => $row)
                            <tr>
                                <td class="index-cell">{{ $idx + 1 }}</td>
                                <td class="date-cell">
                                    {{ optional($row->fecha)->format('d/m/Y H:i') ?? '—' }}
                                </td>
                                <td>{{ $fmt($row->hum_value) }}</td>
                                <td>{{ $fmt($row->tam_value) }}</td>
                                <td>{{ $fmt($row->tagua_value) }}</td>
                                <td>{{ $fmt($row->ph_value) }}</td>
                                <td>{{ $fmt($row->ce_value) }}</td>
                                <td>{{ $fmt($row->us_value) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

{{-- FOOTER --}}
<div class="footer">
    <table class="footer-table">
        <tr>
            <td>
                HydroBox · Historial de sensores
            </td>
            <td class="text-right">
                Generado el {{ $generatedAt->format('d/m/Y H:i') }}
            </td>
        </tr>
    </table>
</div>

</body>
</html>
