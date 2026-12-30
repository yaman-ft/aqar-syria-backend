Set-StrictMode -Version Latest

$script:PreviewBackendRoot = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$script:PreviewRoot = Join-Path $script:PreviewBackendRoot '.preview'
$script:PreviewStatePath = Join-Path $script:PreviewRoot 'state.json'

function Ensure-PreviewRoot {
    if (-not (Test-Path -LiteralPath $script:PreviewRoot)) {
        New-Item -ItemType Directory -Path $script:PreviewRoot -Force | Out-Null
    }
}

function Get-PreviewState {
    if (-not (Test-Path -LiteralPath $script:PreviewStatePath)) {
        throw "Preview is not initialized. Run start-preview.ps1 first."
    }

    return ConvertTo-PreviewHashtable (Get-Content -Raw -LiteralPath $script:PreviewStatePath | ConvertFrom-Json)
}

function ConvertTo-PreviewHashtable($InputObject) {
    if ($null -eq $InputObject) { return $null }
    if ($InputObject -is [System.Collections.IDictionary]) {
        $result = @{}
        foreach ($key in $InputObject.Keys) { $result[$key] = ConvertTo-PreviewHashtable $InputObject[$key] }
        return $result
    }
    if ($InputObject -is [pscustomobject]) {
        $result = @{}
        foreach ($property in $InputObject.PSObject.Properties) {
            $result[$property.Name] = ConvertTo-PreviewHashtable $property.Value
        }
        return $result
    }
    if ($InputObject -is [System.Collections.IEnumerable] -and $InputObject -isnot [string]) {
        return @($InputObject | ForEach-Object { ConvertTo-PreviewHashtable $_ })
    }

    return $InputObject
}

function Save-PreviewState([hashtable]$State) {
    Ensure-PreviewRoot
    $State | ConvertTo-Json -Depth 10 | Set-Content -LiteralPath $script:PreviewStatePath -Encoding utf8
}

function New-PreviewToken([int]$Bytes = 24) {
    $buffer = New-Object byte[] $Bytes
    $generator = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $generator.GetBytes($buffer)
    $generator.Dispose()

    return [Convert]::ToBase64String($buffer).TrimEnd('=').Replace('+', '-').Replace('/', '_')
}

function New-PreviewKey {
    $buffer = New-Object byte[] 32
    $generator = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $generator.GetBytes($buffer)
    $generator.Dispose()

    return 'base64:' + [Convert]::ToBase64String($buffer)
}

function Initialize-PreviewState {
    Ensure-PreviewRoot
    if (Test-Path -LiteralPath $script:PreviewStatePath) {
        return Get-PreviewState
    }

    $state = [ordered]@{
        db_host = if ($env:PREVIEW_PG_HOST) { $env:PREVIEW_PG_HOST } else { '127.0.0.1' }
        db_port = if ($env:PREVIEW_PG_PORT) { $env:PREVIEW_PG_PORT } else { '55483' }
        db_name = if ($env:PREVIEW_DB_NAME) { $env:PREVIEW_DB_NAME } else { 'aqar_preview_demo' }
        db_user = if ($env:PREVIEW_PG_USER) { $env:PREVIEW_PG_USER } else { 'postgres' }
        db_password = if ($null -ne $env:PREVIEW_PG_PASSWORD) { $env:PREVIEW_PG_PASSWORD } else { '' }
        app_key = if ($env:PREVIEW_APP_KEY) { $env:PREVIEW_APP_KEY } else { New-PreviewKey }
        demo_password = if ($env:PREVIEW_DEMO_PASSWORD) { $env:PREVIEW_DEMO_PASSWORD } else { 'Demo-' + (New-PreviewToken 18) }
        auth_user = if ($env:PREVIEW_AUTH_USER) { $env:PREVIEW_AUTH_USER } else { 'client' }
        auth_password = if ($env:PREVIEW_AUTH_PASSWORD) { $env:PREVIEW_AUTH_PASSWORD } else { 'Preview-' + (New-PreviewToken 18) }
        public_url = ''
        process_ids = @{}
    }
    Save-PreviewState $state

    return $state
}

function Set-PreviewEnvironment([hashtable]$State) {
    if (-not $State.public_url) {
        throw 'The Cloudflare preview URL is not available yet.'
    }

    $public = [Uri]$State.public_url
    $env:APP_ENV = 'preview'
    $env:APP_DEBUG = 'false'
    $env:APP_KEY = $State.app_key
    $env:APP_URL = $State.public_url
    $env:SPA_URL = $State.public_url
    $env:DB_CONNECTION = 'pgsql'
    $env:DB_HOST = $State.db_host
    $env:DB_PORT = [string]$State.db_port
    $env:DB_DATABASE = $State.db_name
    $env:DB_USERNAME = $State.db_user
    $env:DB_PASSWORD = $State.db_password
    $env:SESSION_DRIVER = 'database'
    $env:SESSION_COOKIE = 'aqar-preview-session'
    $env:SESSION_DOMAIN = ''
    $env:SESSION_SECURE_COOKIE = 'true'
    $env:SESSION_HTTP_ONLY = 'true'
    $env:SESSION_SAME_SITE = 'lax'
    $env:SANCTUM_STATEFUL_DOMAINS = "$($public.Host),127.0.0.1:4300"
    $env:CORS_ALLOWED_ORIGINS = $State.public_url
    $env:QUEUE_CONNECTION = 'marketplace'
    $env:CACHE_STORE = 'database'
    $env:MAIL_MAILER = 'smtp'
    $env:MAIL_HOST = '127.0.0.1'
    $env:MAIL_PORT = '1025'
    $env:MAIL_FROM_ADDRESS = 'demo@preview.invalid'
    $env:MAIL_FROM_NAME = 'AqarSyriaNL Demo'
    $env:FILESYSTEM_DISK = 'public'
    $env:LOG_CHANNEL = 'single'
    $env:LOG_LEVEL = 'warning'
    $env:PREVIEW_DEMO_PASSWORD = $State.demo_password
    $frontendRoot = if ($State.ContainsKey('frontend_root') -and $State['frontend_root']) { $State['frontend_root'] } elseif ($env:PREVIEW_FRONTEND_ROOT) { $env:PREVIEW_FRONTEND_ROOT } else { 'C:\Users\MSI\Desktop\aqar-syria-frontend-main' }
    $env:PREVIEW_MEDIA_SOURCE = Join-Path $frontendRoot 'public/governorates/damascus.jpg'
}

function Start-PreviewProcess([string]$FilePath, [string[]]$ArgumentList, [string]$WorkingDirectory, [string]$Name) {
    Ensure-PreviewRoot
    $stdout = Join-Path $script:PreviewRoot "$Name.out.log"
    $stderr = Join-Path $script:PreviewRoot "$Name.err.log"
    return Start-Process -FilePath $FilePath -ArgumentList $ArgumentList -WorkingDirectory $WorkingDirectory `
        -WindowStyle Hidden -RedirectStandardOutput $stdout -RedirectStandardError $stderr -PassThru
}

function Wait-PreviewPort([int]$Port, [int]$TimeoutSeconds = 30) {
    $deadline = (Get-Date).AddSeconds($TimeoutSeconds)
    do {
        $open = Test-NetConnection -ComputerName '127.0.0.1' -Port $Port -InformationLevel Quiet
        if ($open) { return }
        Start-Sleep -Milliseconds 500
    } while ((Get-Date) -lt $deadline)

    throw "Port $Port did not open within $TimeoutSeconds seconds."
}

function Ensure-Cloudflared {
    Ensure-PreviewRoot
    $path = Join-Path $script:PreviewRoot 'cloudflared.exe'
    if (Test-Path -LiteralPath $path) { return $path }

    $uri = 'https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe'
    $checksumUri = "$uri.sha256"
    $checksumPath = Join-Path $script:PreviewRoot 'cloudflared.sha256'
    Invoke-WebRequest -Uri $uri -OutFile $path
    Invoke-WebRequest -Uri $checksumUri -OutFile $checksumPath
    $expected = ((Get-Content -Raw -LiteralPath $checksumPath) -split '\s+')[0].ToLowerInvariant()
    $actual = (Get-FileHash -Algorithm SHA256 -LiteralPath $path).Hash.ToLowerInvariant()
    if ($expected -ne $actual) {
        Remove-Item -LiteralPath $path, $checksumPath -Force
        throw 'Cloudflared checksum verification failed.'
    }
    Remove-Item -LiteralPath $checksumPath -Force

    return $path
}

function Start-PreviewTunnel([hashtable]$State) {
    $cloudflared = Ensure-Cloudflared
    $process = Start-PreviewProcess $cloudflared @('tunnel', '--url', 'http://127.0.0.1:4300', '--no-autoupdate', '--protocol', 'http2') $script:PreviewBackendRoot 'cloudflared'
    $State.process_ids['cloudflared'] = $process.Id
    Save-PreviewState $State

    $log = Join-Path $script:PreviewRoot 'cloudflared.out.log'
    $errorLog = Join-Path $script:PreviewRoot 'cloudflared.err.log'
    $deadline = (Get-Date).AddSeconds(45)
    do {
        $combinedLog = ''
        if (Test-Path -LiteralPath $log) { $combinedLog += Get-Content -Raw -LiteralPath $log }
        if (Test-Path -LiteralPath $errorLog) { $combinedLog += Get-Content -Raw -LiteralPath $errorLog }
        if ($combinedLog) {
            $match = [regex]::Match($combinedLog, 'https://[a-z0-9-]+\.trycloudflare\.com')
            if ($match.Success) {
                $State.public_url = $match.Value
                Save-PreviewState $State
                return $State.public_url
            }
        }
        if ($process.HasExited) { break }
        Start-Sleep -Milliseconds 750
    } while ((Get-Date) -lt $deadline)

    throw 'Cloudflare Quick Tunnel did not provide a public URL. Review .preview/cloudflared.*.log.'
}

function Test-PreviewExternal([hashtable]$State) {
    $token = [Convert]::ToBase64String([Text.Encoding]::ASCII.GetBytes("$($State.auth_user):$($State.auth_password)"))
    try {
        $response = Invoke-WebRequest -Uri $State.public_url -Headers @{ Authorization = "Basic $token" } -UseBasicParsing -TimeoutSec 20
        if ($response.StatusCode -ne 200) { throw "HTTP $($response.StatusCode)" }
    } catch {
        throw "External preview HTTPS check failed for $($State.public_url): $($_.Exception.Message)"
    }
}

function Stop-PreviewProcessTree([int]$ProcessId) {
    $children = Get-CimInstance Win32_Process -ErrorAction SilentlyContinue |
        Where-Object { $_.ParentProcessId -eq $ProcessId } |
        Select-Object -ExpandProperty ProcessId
    foreach ($child in $children) { Stop-PreviewProcessTree ([int]$child) }
    Stop-Process -Id $ProcessId -Force -ErrorAction SilentlyContinue
}

function Start-PreviewWorkers([hashtable]$State) {
    Set-PreviewEnvironment $State
    $queue = Start-PreviewProcess (Get-Command php).Source @('artisan', 'queue:work', 'marketplace', '--queue=marketplace', '--sleep=1', '--tries=3', '--timeout=60') $script:PreviewBackendRoot 'queue-worker'
    $scheduler = Start-PreviewProcess (Get-Command php).Source @('artisan', 'schedule:work', '--no-interaction') $script:PreviewBackendRoot 'scheduler'
    $State.process_ids['queue'] = $queue.Id
    $State.process_ids['scheduler'] = $scheduler.Id
    Save-PreviewState $State
}
