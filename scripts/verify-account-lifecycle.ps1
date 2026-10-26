[CmdletBinding()]
param([string]$PhpPath = 'php')

$ErrorActionPreference = 'Stop'
$web = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$marker = [guid]::NewGuid().ToString()
$container = 'hydrobox-account-test-' + $marker
$created = $false
$previousPort = $env:HYDROBOX_ACCOUNT_TEST_PORT
$previousMarker = $env:HYDROBOX_ACCOUNT_TEST_MARKER
Push-Location -LiteralPath $web
try {
    # Dedicated RAM-only database, random loopback port, no persistent volume.
    docker run -d --rm --name $container --label "hydrobox.test-marker=$marker" `
        --tmpfs /var/lib/mysql:rw,size=512m -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 `
        -p 127.0.0.1::3306 mariadb:10.6.23 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Could not create temporary account database.' }
    $created = $true
    $ready = $false
    for ($attempt = 0; $attempt -lt 40; $attempt++) {
        $state = docker exec $container mariadb -uroot -N -B -e 'SELECT @@skip_networking;' 2>$null
        if ($LASTEXITCODE -eq 0 -and $state -eq '0') { $ready = $true; break }
        Start-Sleep -Seconds 1
    }
    if (-not $ready) { throw 'Temporary MariaDB did not become ready.' }
    "CREATE DATABASE account_test; CREATE TABLE account_test.fixture_guard (marker VARCHAR(36) NOT NULL); INSERT INTO account_test.fixture_guard VALUES ('$marker');" |
        docker exec -i $container mariadb -uroot
    if ($LASTEXITCODE -ne 0) { throw 'Temporary guard creation failed.' }
    $binding = docker port $container 3306/tcp
    if ($LASTEXITCODE -ne 0 -or $binding -notmatch '^127\.0\.0\.1:([0-9]+)$') {
        throw 'Expected isolated random loopback port.'
    }
    $env:HYDROBOX_ACCOUNT_TEST_PORT = $Matches[1]
    $env:HYDROBOX_ACCOUNT_TEST_MARKER = $marker
    & $PhpPath vendor/bin/pest tests/Integration/AccountLifecycleTest.php tests/Integration/SharedMariaDbDatabaseTest.php --compact
    if ($LASTEXITCODE -ne 0) { throw 'Account lifecycle integration tests failed.' }
} finally {
    if ($created) {
        $owned = docker inspect -f '{{ index .Config.Labels "hydrobox.test-marker" }}' $container
        if ($owned -eq $marker -and $container -match '^hydrobox-account-test-[0-9a-f-]{36}$') {
            docker rm -f $container | Out-Null
        } else {
            Write-Warning 'Ownership check failed: preserving container.'
        }
    }
    $env:HYDROBOX_ACCOUNT_TEST_PORT = $previousPort
    $env:HYDROBOX_ACCOUNT_TEST_MARKER = $previousMarker
    Pop-Location
}
