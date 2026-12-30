param([switch]$Quiet)
. "$PSScriptRoot/preview-common.ps1"

$state = Get-PreviewState
if ($state.process_ids.ContainsKey('queue') -and (Get-Process -Id ([int]$state.process_ids['queue']) -ErrorAction SilentlyContinue)) {
    if (-not $Quiet) { Write-Output 'Preview workers are already running.' }
    return
}

Start-PreviewWorkers $state
if (-not $Quiet) { Write-Output 'Preview queue worker and scheduler started.' }
