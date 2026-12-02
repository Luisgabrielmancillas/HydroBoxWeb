<?php

function infrastructureDocument(string $relativePath): string
{
    $contents = file_get_contents(__DIR__.'/../../'.$relativePath);

    expect($contents)->not->toBeFalse();

    return $contents;
}

test('WB-005 keeps production deployment explicitly pending', function () {
    $design = infrastructureDocument('docs/WB_005_INFRASTRUCTURE_DESIGN.md');
    $runbook = infrastructureDocument(
        'docs/runbooks/UNIVERSITY_SERVER_OPERATIONS.md',
    );

    expect($design)
        ->toContain('DESIGN COMPLETE / IMPLEMENTATION AND DEPLOYMENT PENDING')
        ->toContain('La elección del runtime permanece **PROPOSED**')
        ->toContain('No acredita acceso al servidor')
        ->and($runbook)
        ->toContain('PLANNED / NO DEPLOYMENT EXECUTED')
        ->toContain('dependen del runtime autorizado por Universidad');
});

test('WB-005 documents private data services and authenticated TLS ingress', function () {
    $design = infrastructureDocument('docs/WB_005_INFRASTRUCTURE_DESIGN.md');

    expect($design)
        ->toContain('HTTPS 443')
        ->toContain('MQTTS 8883')
        ->toContain('MariaDB nunca publica')
        ->toContain('anonymous=false')
        ->toContain('Identidades DB separadas')
        ->toContain('Identidades MQTT separadas por dispositivo Edge')
        ->toContain('Deny-by-default');
});

test('WB-005 covers recovery observability and immutable promotion', function () {
    $design = infrastructureDocument('docs/WB_005_INFRASTRUCTURE_DESIGN.md');
    $runbook = infrastructureDocument(
        'docs/runbooks/UNIVERSITY_SERVER_OPERATIONS.md',
    );

    expect($design)
        ->toContain('restore drill')
        ->toContain('Logs estructurados')
        ->toContain('Un artefacto inmutable')
        ->toContain('SBOM')
        ->and($runbook)
        ->toContain('## Rollback')
        ->toContain('## Restore drill aislado')
        ->toContain('## Incidente / disaster recovery');
});

test('examples identify Core v10 without embedding a real password', function () {
    $environment = infrastructureDocument('.env.example');
    $database = infrastructureDocument('config/database.php');

    expect($environment)
        ->toContain('HydroBox Core v10')
        ->not->toContain('HydroBox Core v6')
        ->toContain('DB_PASSWORD=<secret>')
        ->toContain('HYDROBOX_CORE_DB_PASSWORD=<secret>')
        ->and($database)
        ->toContain('HydroBox Core v10')
        ->not->toContain('HydroBox Core v6');
});
