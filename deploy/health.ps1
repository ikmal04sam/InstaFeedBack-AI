# Return only aggregate resource usage and the status of the launcher's PHP process.
$ErrorActionPreference = 'Stop'
$stats = @{ cpu = $null; ram = $null; worker = 'unknown' }
try {
    $counter = [System.Diagnostics.PerformanceCounter]::new('Processor', '% Processor Time', '_Total')
    $null = $counter.NextValue()
    Start-Sleep -Milliseconds 350
    $stats.cpu = [math]::Round($counter.NextValue(), 1)
} catch {} finally { if ($counter) { $counter.Dispose() } }
try {
    Add-Type -AssemblyName Microsoft.VisualBasic
    $info = New-Object Microsoft.VisualBasic.Devices.ComputerInfo
    $stats.ram = [math]::Round(100 * (1 - $info.AvailablePhysicalMemory / $info.TotalPhysicalMemory), 1)
} catch {}
try {
    $file = Join-Path $PSScriptRoot '..\storage\logs\worker.process'
    if (Test-Path $file) {
        $workerId = [int](Get-Content -LiteralPath $file -First 1)
        $process = Get-Process -Id $workerId -ErrorAction SilentlyContinue
        $stats.worker = 'stopped'
        if ($process -and $process.ProcessName -eq 'php' -and $process.StartTime -le (Get-Item $file).LastWriteTime.AddSeconds(1)) {
            $stats.worker = 'running'
        }
    }
} catch {}
$stats | ConvertTo-Json -Compress
