. "$PSScriptRoot/preview-common.ps1"

if (-not (Test-Path -LiteralPath $script:PreviewStatePath)) {
    Write-Output 'Preview is not running.'
    return
}

$state = Get-PreviewState
foreach ($name in @('scheduler', 'queue', 'gateway', 'angular', 'laravel', 'cloudflared')) {
    if ($state.process_ids.ContainsKey($name)) {
        $id = [int]$state.process_ids[$name]
        if (Get-Process -Id $id -ErrorAction SilentlyContinue) {
            Stop-PreviewProcessTree $id
        }
    }
}

Remove-Item -LiteralPath $script:PreviewStatePath -Force
Write-Output 'Preview services stopped and local preview state removed.'
