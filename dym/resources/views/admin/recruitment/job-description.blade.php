@php
    $hiring = $application->hiring ?? [];
    $meta = array_filter([
        'Titulaire' => $application->candidate->display_name,
        'Site' => $hiring['site']['name'] ?? null,
        'Département' => $hiring['department']['name'] ?? null,
        'Contrat' => $hiring['contract_type'] ?? null,
    ]);
    $columns = [
        'technical_skills' => 'Savoir-faire',
        'soft_skills' => 'Savoir-être',
    ];
    $lists = [
        'objectives' => 'Objectifs des six premiers mois',
        'onboarding' => 'Accompagnement et formation',
        'conditions' => 'Conditions du poste',
    ];
@endphp
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Fiche de poste - {{ $description['title'] }}</title>
    <style>
        @page { margin: 38pt 42pt 52pt; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: #25231f;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9.5pt;
            line-height: 1.5;
        }
        h1, h2, h3, p { margin-top: 0; }
        h1 { margin-bottom: 6pt; font-size: 22pt; line-height: 1.15; letter-spacing: -0.4pt; }
        h2 {
            margin: 0 0 10pt;
            padding-bottom: 5pt;
            border-bottom: 1.5pt solid #c8a96a;
            color: #171713;
            font-size: 12.5pt;
        }
        h3 { margin-bottom: 4pt; font-size: 10pt; }
        p { margin-bottom: 7pt; }
        ul { margin: 3pt 0 0; padding-left: 15pt; }
        li { margin-bottom: 3pt; }
        .header { margin-bottom: 18pt; padding-bottom: 11pt; border-bottom: 2pt solid #171713; }
        .header-table { width: 100%; border-collapse: collapse; }
        .header-table td { padding: 0; vertical-align: middle; }
        .header-table td:last-child { text-align: right; }
        .brand { color: #171713; font-size: 16pt; font-weight: bold; letter-spacing: 1.3pt; }
        .brand-accent { color: #b18d49; }
        .document-label { color: #6f6b63; font-size: 7.5pt; letter-spacing: 0.7pt; text-transform: uppercase; }
        .eyebrow { margin-bottom: 5pt; color: #8c6c32; font-size: 8pt; font-weight: bold; letter-spacing: 0.8pt; text-transform: uppercase; }
        .meta { width: 100%; margin: 12pt 0 18pt; border-collapse: collapse; }
        .meta td { padding: 8pt 9pt; border: 1pt solid #dedbd4; vertical-align: top; }
        .meta-label { display: block; margin-bottom: 2pt; color: #77726a; font-size: 7pt; text-transform: uppercase; }
        .meta-value { font-weight: bold; }
        .panel { margin-bottom: 16pt; padding: 11pt 12pt; background: #f5f2eb; }
        .section { margin-bottom: 17pt; }
        .mission { margin-bottom: 10pt; padding-left: 10pt; border-left: 2pt solid #c8a96a; page-break-inside: avoid; }
        .columns { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .columns td { width: 50%; padding: 0 12pt 0 0; vertical-align: top; }
        .columns td + td { padding: 0 0 0 12pt; border-left: 1pt solid #dedbd4; }
        .keep { page-break-inside: avoid; }
        .muted { color: #6f6b63; }
        .signatures { width: 100%; margin-top: 26pt; border-collapse: collapse; page-break-inside: avoid; }
        .signatures td { width: 50%; height: 62pt; padding: 8pt 9pt; border: 1pt solid #dedbd4; vertical-align: top; color: #77726a; font-size: 8pt; }
        .footer {
            position: fixed;
            right: 0;
            bottom: -32pt;
            left: 0;
            padding-top: 6pt;
            border-top: 0.6pt solid #d8d3c9;
            color: #77726a;
            font-size: 7.5pt;
        }
    </style>
</head>
<body>
    <div class="footer">
        <span>Fiche de poste - DYM Manufacture{{ $application->job_description_at ? ' - mise à jour le '.$application->job_description_at->format('d/m/Y') : '' }}</span>
    </div>

    <div class="header">
        <table class="header-table"><tr>
            <td><span class="brand">DYM<span class="brand-accent">.</span></span></td>
            <td><span class="document-label">Fiche de poste</span></td>
        </tr></table>
    </div>

    <div class="eyebrow">Fiche de poste</div>
    <h1>{{ $description['title'] }}</h1>
    <p class="muted">Rattachement : {{ $description['reports_to'] }}</p>

    @if ($meta !== [])
        <table class="meta"><tr>
            @foreach ($meta as $label => $value)
                <td><span class="meta-label">{{ $label }}</span><span class="meta-value">{{ $value }}</span></td>
            @endforeach
        </tr></table>
    @endif

    <div class="panel"><strong>Finalité du poste</strong><br>{{ $description['purpose'] }}</div>

    <div class="section">
        <h2>Missions principales</h2>
        @foreach ($description['missions'] as $mission)
            <div class="mission">
                <h3>{{ $loop->iteration }}. {{ $mission['title'] }}</h3>
                @if ($mission['tasks'] !== [])
                    <ul>
                        @foreach ($mission['tasks'] as $task)
                            <li>{{ $task }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endforeach
    </div>

    <div class="section keep">
        <h2>Compétences attendues</h2>
        <table class="columns"><tr>
            @foreach ($columns as $key => $label)
                <td>
                    <h3>{{ $label }}</h3>
                    <ul>
                        @forelse ($description[$key] as $item)
                            <li>{{ $item }}</li>
                        @empty
                            <li class="muted">À préciser</li>
                        @endforelse
                    </ul>
                </td>
            @endforeach
        </tr></table>
    </div>

    @foreach ($lists as $key => $label)
        @if ($description[$key] !== [])
            <div class="section keep">
                <h2>{{ $label }}</h2>
                <ul>
                    @foreach ($description[$key] as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    @endforeach

    <table class="signatures"><tr>
        <td>Le titulaire du poste<br>Date et signature</td>
        <td>Le responsable hiérarchique<br>Date et signature</td>
    </tr></table>
</body>
</html>
