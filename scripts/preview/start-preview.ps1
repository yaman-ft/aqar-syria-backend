param(
    [string]$FrontendRoot = '',
    [switch]$SkipSeed
)
. "$PSScriptRoot/preview-common.ps1"

if (-not $FrontendRoot) {
    $FrontendRoot = if ($env:AQAR_FRONTEND_ROOT) { $env:AQAR_FRONTEND_ROOT } else { 'C:\Users\MSI\Desktop\aqar-syria-frontend-main' }
}
$FrontendRoot = (Resolve-Path $FrontendRoot).Path
$state = Initialize-PreviewState
$state.frontend_root = $FrontendRoot
Save-PreviewState $state
$env:PREVIEW_FRONTEND_ROOT = $FrontendRoot

try {
    $url = & "$PSScriptRoot/start-tunnel.ps1" -Quiet
    $state = Get-PreviewState
    Set-PreviewEnvironment $state

    & (Get-Command php).Source (Join-Path $script:PreviewBackendRoot 'scripts/preview/ensure-preview-database.php')
    if ($LASTEXITCODE -ne 0) { throw 'Preview PostgreSQL database check failed.' }

    & (Get-Command php).Source 'artisan' 'migrate' '--force'
    if ($LASTEXITCODE -ne 0) { throw 'Preview migrations failed.' }
    if (-not $SkipSeed) {
        & (Get-Command php).Source 'artisan' 'db:seed' '--class=AuthorizationSeeder'
        & (Get-Command php).Source 'artisan' 'db:seed' '--class=ReferenceDataSeeder'
        & (Get-Command php).Source 'artisan' 'geography:import-public-centers' '--apply'
        & (Get-Command php).Source 'artisan' 'db:seed' '--class=PreviewDemoSeeder'
        if ($LASTEXITCODE -ne 0) { throw 'Preview seed failed.' }
    }

    $laravel = Start-PreviewProcess (Get-Command php).Source @('artisan', 'serve', '--host=127.0.0.1', '--port=8000', '--no-reload') $script:PreviewBackendRoot 'laravel'
    $state.process_ids['laravel'] = $laravel.Id
    Wait-PreviewPort 8000

    $angular = Start-PreviewProcess (Get-Command npm.cmd).Source @('start', '--', '--host', '127.0.0.1', '--port', '4200', '--no-live-reload') $FrontendRoot 'angular'
    $state.process_ids['angular'] = $angular.Id
    Wait-PreviewPort 4200 60

    $env:PREVIEW_AUTH_USER = $state.auth_user
    $env:PREVIEW_AUTH_PASSWORD = $state.auth_password
    $env:PREVIEW_PUBLIC_URL = $state.public_url
    $gateway = Start-PreviewProcess (Get-Command node).Source @('tools/preview-gateway.mjs') $FrontendRoot 'preview-gateway'
    $state.process_ids['gateway'] = $gateway.Id
    Wait-PreviewPort 4300
    Save-PreviewState $state
    Test-PreviewExternal $state

    Start-PreviewWorkers $state

    Write-Output "Preview URL: $($state.public_url)"
    Write-Output "Preview access user: $($state.auth_user)"
    Write-Output 'Preview access password is stored locally in .preview/state.json; do not commit or publish it.'
    Write-Output 'Demo accounts: seeker@example.test, owner@example.test, company.admin@example.test, company.employee@example.test'
    Write-Output 'Demo password is stored locally in .preview/state.json; do not commit or publish it.'
}
catch {
    Write-Error $_
    if (Test-Path -LiteralPath $script:PreviewStatePath) { & "$PSScriptRoot/stop-preview.ps1" }
    exit 1
}
