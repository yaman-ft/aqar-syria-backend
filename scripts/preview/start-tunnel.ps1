param([switch]$Quiet)
. "$PSScriptRoot/preview-common.ps1"

$state = Initialize-PreviewState
if ($state.process_ids.ContainsKey('cloudflared')) {
    $existing = Get-Process -Id ([int]$state.process_ids['cloudflared']) -ErrorAction SilentlyContinue
    if ($existing) {
        if (-not $Quiet) { Write-Output "Cloudflare tunnel already running at $($state.public_url)" }
        return $state.public_url
    }
}

$url = Start-PreviewTunnel $state
if (-not $Quiet) { Write-Output "Cloudflare Quick Tunnel: $url" }
return $url
