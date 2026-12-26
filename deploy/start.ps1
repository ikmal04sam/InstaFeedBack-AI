$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot
$logs = "$root\storage\logs"
$apache = 'C:\xampp\apache\bin\httpd.exe'
$php = 'C:\xampp\php\php.exe'
$conf = "$PSScriptRoot\instafeedback.conf"
function Start-LocalService($name, $exe, $arguments, $directory) {
    $process = Start-Process -FilePath $exe -ArgumentList $arguments -WorkingDirectory $directory -WindowStyle Hidden -PassThru -RedirectStandardOutput "$logs\$name.stdout.log" -RedirectStandardError "$logs\$name.stderr.log"
    Set-Content "$logs\$name.process" $process.Id
    Write-Output "$name started (PID $($process.Id))"
}
function Test-LocalPort($port) {
    return [bool]([Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners() | Where-Object Port -eq $port)
}
if ((Test-Path "$root\public\hot") -or !(Test-Path "$root\public\build\manifest.json")) {
    throw 'Stop Vite and run npm run build first.'
}
& $apache -t -f $conf
if ($LASTEXITCODE) { throw 'Invalid Apache configuration.' }
if (!(Test-LocalPort 11434)) {
    Start-LocalService 'ollama' (Get-Command ollama.exe).Source 'serve' $root
}
if (!(Test-LocalPort 8081)) {
    Start-LocalService 'grammar' (Get-Command java.exe).Source '-Xmx1g -cp storage/app/languagetool/LanguageTool-6.6/languagetool-server.jar org.languagetool.server.HTTPServer --port 8081' $root
}
if (!(Test-LocalPort 5001)) {
    $previous = $env:RAG_API_KEY
    try {
        $env:RAG_API_KEY = (Get-Content "$root\.env" | Where-Object { $_ -match '^RAG_API_KEY=' }) -replace '^RAG_API_KEY=', ''
        if (!$env:RAG_API_KEY) { throw 'RAG_API_KEY missing' }
        Start-LocalService 'grading' (Get-Command python.exe).Source '-B app.py' "$root\RAG"
    } finally { $env:RAG_API_KEY = $previous }
}
for ($i=0; $i -lt 60 -and !(Test-LocalPort 5001); $i++) { Start-Sleep 1 }
if ((Invoke-RestMethod http://127.0.0.1:5001/api/health -TimeoutSec 5).status -ne 'ok') { throw 'Grading API unavailable' }
$worker = "$logs\worker.process"
if (!(Test-Path $worker) -or !(Get-Process -Id (Get-Content $worker) -ErrorAction SilentlyContinue | Where-Object ProcessName -eq 'php')) {
    Start-LocalService 'worker' $php 'artisan queue:work database --sleep=2 --tries=1 --timeout=540' $root
}
if (!(Test-LocalPort 8787)) {
    Start-LocalService 'web' $apache "-f $conf" $root
}
Start-Sleep -Seconds 2
foreach ($port in 8787,5001,8081,11434) {
    $listeners = [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners() | Where-Object Port -eq $port
    if (!$listeners) { throw "Port $port is offline. Check storage/logs." }
    foreach ($listener in $listeners) {
        if (![Net.IPAddress]::IsLoopback($listener.Address)) { throw "Port $port is not local-only. Check the service configuration." }
    }
}
Get-Process -Id (Get-Content $worker) -ErrorAction Stop | Out-Null
& curl.exe --fail --silent --show-error --max-time 10 --output NUL -H 'Host: instafeedback.xyz' -H 'X-Forwarded-Proto: https' http://127.0.0.1:8787/login
if ($LASTEXITCODE) { throw 'Local login health check failed.' }
Write-Output 'InstaFeedback login is ready on the local tunnel origin.'
