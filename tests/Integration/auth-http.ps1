param(
    [string] $Php = 'php',
    [int] $Port = 18085
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$phpCommand = (Get-Command $Php).Source
$origin = 'http://127.0.0.1:4200'
$base = "http://127.0.0.1:$Port"
$directory = Join-Path ([System.IO.Path]::GetTempPath()) ("aqar-auth-" + [guid]::NewGuid())
New-Item -ItemType Directory -Path $directory | Out-Null
$database = Join-Path $directory 'auth.sqlite'
New-Item -ItemType File -Path $database | Out-Null
$key = New-Object byte[] 32
$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
$rng.GetBytes($key)
$rng.Dispose()

$settings = @{
    APP_ENV = 'local'
    APP_DEBUG = 'false'
    APP_KEY = 'base64:' + [Convert]::ToBase64String($key)
    APP_URL = $base
    APP_CONFIG_CACHE = (Join-Path $directory 'config.php')
    APP_ROUTES_CACHE = (Join-Path $directory 'routes.php')
    DB_CONNECTION = 'sqlite'
    DB_DATABASE = $database
    DB_URL = 'null'
    CACHE_STORE = 'array'
    SESSION_DRIVER = 'database'
    SESSION_CONNECTION = 'sqlite'
    SESSION_TABLE = 'sessions'
    SESSION_COOKIE = 'aqar_auth_http_session'
    SESSION_DOMAIN = 'null'
    SESSION_SECURE_COOKIE = 'false'
    SANCTUM_STATEFUL_DOMAINS = '127.0.0.1:4200'
    CORS_ALLOWED_ORIGINS = $origin
    MAIL_MAILER = 'array'
    MAIL_FROM_ADDRESS = 'auth-http@example.test'
    MAIL_FROM_NAME = 'HTTP test'
    LOG_CHANNEL = 'stderr'
    BCRYPT_ROUNDS = '4'
}
$previous = @{}
$server = $null
$client = $null
$container = [System.Net.CookieContainer]::new()

function Invoke-Check {
    param(
        [string] $Method,
        [string] $Path,
        [int] $Expected,
        [string] $RequestOrigin = $origin,
        [string] $Token = '',
        [string] $Body,
        [hashtable] $Headers = @{}
    )

    $request = [System.Net.Http.HttpRequestMessage]::new([System.Net.Http.HttpMethod]::new($Method), "$base$Path")
    try {
        $request.Headers.Add('Accept', 'application/json')
        if ($RequestOrigin) { $request.Headers.Add('Origin', $RequestOrigin) }
        if ($Token) { $request.Headers.Add('X-XSRF-TOKEN', $Token) }
        foreach ($header in $Headers.Keys) { $request.Headers.Add($header, $Headers[$header]) }
        if ($Body) { $request.Content = [System.Net.Http.StringContent]::new($Body, [Text.Encoding]::UTF8, 'application/json') }
        $response = $client.SendAsync($request).GetAwaiter().GetResult()
        if ([int]$response.StatusCode -ne $Expected) {
            throw "$Method $Path returned $([int]$response.StatusCode). Expected $Expected."
        }
        return $response
    } finally {
        $request.Dispose()
    }
}

function Get-CsrfToken {
    $cookie = $container.GetCookies([uri]$base)['XSRF-TOKEN']
    if (-not $cookie -or $cookie.HttpOnly) { throw 'Expected a readable XSRF-TOKEN cookie.' }
    return [uri]::UnescapeDataString($cookie.Value)
}

Push-Location $root
try {
    foreach ($name in $settings.Keys) {
        $previous[$name] = [Environment]::GetEnvironmentVariable($name, 'Process')
        [Environment]::SetEnvironmentVariable($name, $settings[$name], 'Process')
    }

    & $phpCommand artisan migrate --force --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'Isolated SQLite migration failed.' }

    $server = Start-Process -FilePath $phpCommand -ArgumentList @('-S', "127.0.0.1:$Port", '-t', 'public', 'public/index.php') -PassThru -WindowStyle Hidden -RedirectStandardOutput (Join-Path $directory 'server.out') -RedirectStandardError (Join-Path $directory 'server.err')
    Add-Type -AssemblyName System.Net.Http
    $handler = [System.Net.Http.HttpClientHandler]::new()
    $handler.CookieContainer = $container
    $handler.AllowAutoRedirect = $false
    $handler.UseProxy = $false
    $client = [System.Net.Http.HttpClient]::new($handler)
    $client.Timeout = [TimeSpan]::FromSeconds(45)

    $ready = $false
    for ($attempt = 0; $attempt -lt 30 -and -not $ready; $attempt++) {
        if ($server.HasExited) { throw 'The PHP HTTP server exited before it became ready.' }
        try {
            $health = $client.GetAsync("$base/up").GetAwaiter().GetResult()
            $ready = $health.IsSuccessStatusCode
            $health.Dispose()
        } catch [System.Net.Http.HttpRequestException] {}
        if (-not $ready) { Start-Sleep -Milliseconds 200 }
    }
    if (-not $ready) { throw 'The HTTP server did not become ready.' }

    $preflightHeaders = @{
        'Access-Control-Request-Method' = 'POST'
        'Access-Control-Request-Headers' = 'content-type,x-xsrf-token'
    }
    $preflight = Invoke-Check OPTIONS /api/v1/login 204 -Headers $preflightHeaders
    if ($preflight.Headers.GetValues('Access-Control-Allow-Origin') -ne $origin -or
        $preflight.Headers.GetValues('Access-Control-Allow-Credentials') -ne 'true') {
        throw 'Credentialed preflight headers were missing.'
    }
    $untrustedOrigin = 'https://untrusted.example.test'
    $denied = Invoke-Check OPTIONS /api/v1/login 204 -RequestOrigin $untrustedOrigin -Headers $preflightHeaders
    if ($denied.Headers.Contains('Access-Control-Allow-Origin') -and
        ($denied.Headers.GetValues('Access-Control-Allow-Origin') -contains $untrustedOrigin -or
         $denied.Headers.GetValues('Access-Control-Allow-Origin') -contains '*')) {
        throw 'Untrusted CORS origin was allowed.'
    }

    $register = '{"first_name":"HTTP","last_name":"Tester","email":"auth-http@example.test","password":"Isolated-only-password-123","password_confirmation":"Isolated-only-password-123","account_type":"seeker"}'
    $login = '{"email":"auth-http@example.test","password":"Isolated-only-password-123"}'
    $null = Invoke-Check POST /api/v1/register 419 -Body $register
    $null = Invoke-Check GET /sanctum/csrf-cookie 204
    $cookie = $container.GetCookies([uri]$base)['aqar_auth_http_session']
    if (-not $cookie -or -not $cookie.HttpOnly) { throw 'Expected an HttpOnly session cookie.' }
    $null = Invoke-Check POST /api/v1/register 419 -Token 'invalid' -Body $register
    $null = Invoke-Check POST /api/v1/register 401 -RequestOrigin $untrustedOrigin -Token (Get-CsrfToken) -Body $register
    $null = Invoke-Check POST /api/v1/register 201 -Token (Get-CsrfToken) -Body $register
    $null = Invoke-Check POST /api/v1/login 419 -Body $login
    $beforeLogin = Get-CsrfToken
    $null = Invoke-Check POST /api/v1/login 200 -Token $beforeLogin -Body $login
    $null = Invoke-Check GET /api/v1/me 200
    $null = Invoke-Check POST /api/v1/advertiser/properties 419 -Body '{}'
    $null = Invoke-Check POST /api/v1/advertiser/properties 403 -Token (Get-CsrfToken) -Body '{}'
    $null = Invoke-Check POST /api/v1/logout 419 -Token $beforeLogin
    $beforeLogout = Get-CsrfToken
    $null = Invoke-Check POST /api/v1/logout 200 -Token $beforeLogout
    if ($beforeLogout -eq (Get-CsrfToken)) { throw 'Logout did not rotate the CSRF cookie.' }
    $null = Invoke-Check GET /api/v1/me 401

    Write-Output 'HTTP authentication, CSRF, cookie and CORS checks passed.'
} catch {
    $errorLog = Join-Path $directory 'server.err'
    if (Test-Path -LiteralPath $errorLog) {
        Get-Content -LiteralPath $errorLog | ForEach-Object {
            if ($_ -match '\[object\] \(([a-zA-Z0-9_\\]+)\(code: [0-9]+\): (.+?) at [A-Z]:\\') {
                Write-Output "Server exception $($Matches[1])"
            }
        }
    }
    throw
} finally {
    if ($client) { $client.Dispose() }
    if ($server -and -not $server.HasExited) { Stop-Process -Id $server.Id }
    foreach ($name in $previous.Keys) {
        [Environment]::SetEnvironmentVariable($name, $previous[$name], 'Process')
    }
    Pop-Location
    foreach ($file in @('server.out', 'server.err', 'auth.sqlite', 'auth.sqlite-shm', 'auth.sqlite-wal', 'auth.sqlite-journal')) {
        $target = Join-Path $directory $file
        if (Test-Path -LiteralPath $target) { Remove-Item -LiteralPath $target }
    }
    Remove-Item -LiteralPath $directory
}

