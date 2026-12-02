[CmdletBinding()]
param(
    [string]$PhpPath = 'php',
    [string]$CoreRoot = (Join-Path $PSScriptRoot '../../Desktop')
)

$ErrorActionPreference = 'Stop'
$core = (Resolve-Path -LiteralPath $CoreRoot).Path
$web = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
if (-not (Test-Path -LiteralPath (Join-Path $core 'database/core/ddl/tables/30_smart_rules.sql'))) {
    throw 'The canonical Desktop Core v7 checkout is required.'
}
$marker = [guid]::NewGuid().ToString()
$container = 'hydrobox-smart-rule-test-' + $marker
$created = $false
$oldPort = $env:HYDROBOX_SMART_RULE_TEST_PORT
$oldMarker = $env:HYDROBOX_SMART_RULE_TEST_MARKER
Push-Location -LiteralPath $web
try {
    # No persistent volume, no default DB port, no credentials from local .env.
    docker run -d --rm --name $container --label "hydrobox.test-marker=$marker" `
        --tmpfs /var/lib/mysql:rw,size=512m -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 `
        -p 127.0.0.1::3306 mariadb:10.6.23 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Could not create the temporary MariaDB.' }
    $created = $true
    $ready = $false
    for ($attempt = 0; $attempt -lt 40; $attempt++) {
        $state = docker exec $container mariadb -uroot -N -B -e 'SELECT @@skip_networking;' 2>$null
        if ($LASTEXITCODE -eq 0 -and $state -eq '0') { $ready = $true; break }
        Start-Sleep -Seconds 1
    }
    if (-not $ready) { throw 'Temporary MariaDB did not become ready.' }
    Get-Content -LiteralPath (Join-Path $core 'database/scripts/init/00_create_database.sql') -Raw |
        docker exec -i $container mariadb -uroot
    if ($LASTEXITCODE -ne 0) { throw 'Temporary schema creation failed.' }
    foreach ($directory in @('ddl/tables', 'ddl/functions', 'ddl/procedures', 'ddl/triggers', 'ddl/views', 'dml/catalogs', 'dml/seeds')) {
        foreach ($sql in Get-ChildItem -LiteralPath (Join-Path $core "database/core/$directory") -Filter '*.sql' -File | Sort-Object Name) {
            Get-Content -LiteralPath $sql.FullName -Raw | docker exec -i $container mariadb -uroot hydrobox
            if ($LASTEXITCODE -ne 0) { throw "Temporary Core fixture failed: $($sql.Name)" }
        }
    }
    "CREATE TABLE hydrobox.smart_rule_test_guard (marker VARCHAR(36) NOT NULL); INSERT INTO hydrobox.smart_rule_test_guard VALUES ('$marker');" |
        docker exec -i $container mariadb -uroot
    if ($LASTEXITCODE -ne 0) { throw 'Temporary fixture guard failed.' }
    $binding = docker port $container 3306/tcp
    if ($LASTEXITCODE -ne 0 -or $binding -notmatch '^127\.0\.0\.1:([0-9]+)$') {
        throw 'Expected an isolated random loopback port.'
    }
    $env:HYDROBOX_SMART_RULE_TEST_PORT = $Matches[1]
    $env:HYDROBOX_SMART_RULE_TEST_MARKER = $marker
    & $PhpPath vendor/bin/pest tests/Integration/SmartRuleCoreTest.php --compact
    if ($LASTEXITCODE -ne 0) { throw 'Smart Rule Core tests failed.' }
} finally {
    if ($created) {
        $owned = docker inspect -f '{{ index .Config.Labels "hydrobox.test-marker" }}' $container
        if ($owned -eq $marker -and $container -match '^hydrobox-smart-rule-test-[0-9a-f-]{36}$') {
            docker rm -f $container | Out-Null
        } else {
            Write-Warning 'Ownership check failed: preserving the container.'
        }
    }
    $env:HYDROBOX_SMART_RULE_TEST_PORT = $oldPort
    $env:HYDROBOX_SMART_RULE_TEST_MARKER = $oldMarker
    Pop-Location
}
