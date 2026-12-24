<#
Cài, bật, tắt TestManagement trên Windows. Gọi qua install.bat, start.bat, stop.bat ở gốc repo (docs/INSTALL-WINDOWS.md).

Máy đã có PHP / Node / Composer / MySQL phù hợp thì dùng luôn; chưa có thì tải bản chính thức, đối chiếu SHA-256 rồi đặt
trong .runtime/ của repo. Không cần quyền Admin, không sửa PATH hay cài đặt nào của Windows. Không làm được thì dừng và chỉ
cách tự cài.

File này phải giữ BOM UTF-8: Windows PowerShell 5.1 không có BOM sẽ đọc sai tiếng Việt.
#>
param(
    [ValidateSet('install', 'start', 'stop')] [string] $Action = 'install',
    [switch] $Portable,   # bỏ qua PHP và MySQL có sẵn trên máy, chỉ dùng bản trong .runtime
    [switch] $NoBrowser
)

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Console]::OutputEncoding = New-Object System.Text.UTF8Encoding $false
$OutputEncoding = New-Object System.Text.UTF8Encoding $false
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12

$Root = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$Runtime = Join-Path $Root '.runtime'
$Downloads = Join-Path $Runtime 'downloads'
$EnvPath = Join-Path $Root '.env'
$StatePath = Join-Path $Runtime 'state.json'
$Helper = Join-Path $PSScriptRoot 'helper.php'
$DataDir = Join-Path $Runtime 'data'
$Router = Join-Path $Root 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
$WorkerCommand = "`"$(Join-Path $Root 'artisan')`" schedule:work"
$Curl = Join-Path $env:SystemRoot 'System32\curl.exe'
$Tar = Join-Path $env:SystemRoot 'System32\tar.exe'

# ---------- Thông báo ----------

function Write-Step([string] $Text) { Write-Host ''; Write-Host "==> $Text" -ForegroundColor Cyan }
function Write-Ok([string] $Text) { Write-Host "    $Text" -ForegroundColor Green }
function Write-Note([string] $Text) { Write-Host "    $Text" -ForegroundColor Yellow }

# Dừng, nói rõ thiếu gì và tự làm thế nào
function Stop-Setup([string] $Problem, [string[]] $Help = @()) {
    Write-Host ''
    Write-Host "DỪNG LẠI: $Problem" -ForegroundColor Red

    if ($Help.Count -gt 0) {
        Write-Host ''
        Write-Host 'Cách xử lý:' -ForegroundColor Yellow
        $Help | ForEach-Object { Write-Host "  - $_" }
    }

    Write-Host ''
    exit 1
}

$HelpPhp = @(
    'Tự cài PHP 8.4 trở lên, bản 64-bit: https://windows.php.net/download/ (hoặc cài WAMP: https://www.wampserver.com/en/)',
    'Bật các extension: pdo_mysql, mbstring, openssl, fileinfo, zip, gd, curl, sodium, intl',
    'Thêm thư mục chứa php.exe vào PATH, mở cửa sổ mới rồi chạy lại install.bat'
)
$HelpDb = @(
    'Tự cài MySQL 8 (https://dev.mysql.com/downloads/installer/) hoặc MariaDB 10.6 trở lên (https://mariadb.org/download/), rồi bật lên',
    'Tạo một database trống; chép .env.install thành .env và điền DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD',
    'Làm tiếp theo mục "Tự cài bằng tay" trong docs\INSTALL-WINDOWS.md'
)
$HelpVc = @(
    'Cài Microsoft Visual C++ Redistributable (x64) của Microsoft: https://aka.ms/vs/17/release/vc_redist.x64.exe',
    'Cài xong thì chạy lại install.bat'
)

# ---------- Tiện ích ----------

# Chạy chương trình ngoài, hiện kết quả ra màn hình; mã thoát khác 0 thì trả $false
function Invoke-Tool([string] $File, [string[]] $Arguments) {
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue' # PowerShell 5.1 coi mọi dòng stderr là lỗi
    try { & $File @Arguments | Out-Host } finally { $ErrorActionPreference = $old }

    return $LASTEXITCODE -eq 0
}

function Invoke-Helper([string] $Php, [string[]] $Arguments, [string] $InputText = '') {
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $out = if ($InputText -ne '') { $InputText | & $Php $Helper @Arguments 2>$null } else { & $Php $Helper @Arguments 2>$null }
    } catch { return $null } finally { $ErrorActionPreference = $old }

    # PHP có thể in cảnh báo khởi động ra trước: chỉ lấy dòng JSON cuối
    $line = @($out | Where-Object { "$_".StartsWith('{') -or "$_" -eq '[]' }) | Select-Object -Last 1
    if (-not $line) { return $null }
    try { return $line | ConvertFrom-Json } catch { return $null }
}

function Get-State {
    if (Test-Path $StatePath) { return [IO.File]::ReadAllText($StatePath) | ConvertFrom-Json }

    return New-Object PSObject
}

function Set-State([hashtable] $Values) {
    $state = Get-State
    foreach ($key in $Values.Keys) { $state | Add-Member -NotePropertyName $key -NotePropertyValue $Values[$key] -Force }
    [IO.File]::WriteAllText($StatePath, ($state | ConvertTo-Json))
}

function Set-EnvValues([string] $Php, [hashtable] $Values) {
    $result = Invoke-Helper $Php @('env-set', $EnvPath) ($Values | ConvertTo-Json -Compress)
    if (-not $result -or -not $result.ok) { Stop-Setup "Không ghi được file .env: $($result.error)" }
}

function Get-FreePort([int] $From) {
    $used = @([Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners() | ForEach-Object { $_.Port })

    for ($port = $From; $port -lt $From + 200; $port++) {
        if ($used -contains $port) { continue }
        try {
            # Windows có thể giữ riêng một dải cổng (Hyper-V, Docker): phải mở thử mới biết
            $listener = New-Object Net.Sockets.TcpListener ([Net.IPAddress]::Loopback), $port
            $listener.Start(); $listener.Stop()

            return $port
        } catch { continue }
    }

    Stop-Setup "Không còn cổng trống từ $From đến $($From + 199)."
}

function Test-Port([int] $Port) {
    $client = New-Object Net.Sockets.TcpClient
    try { return $client.ConnectAsync('127.0.0.1', $Port).Wait(1500) -and $client.Connected } catch { return $false } finally { $client.Close() }
}

function Get-Text([string] $Url) {
    $text = & $Curl -fsSL --retry 3 --connect-timeout 20 --max-time 60 $Url
    if ($LASTEXITCODE -ne 0) { throw "Không mở được $Url" }

    return ($text -join "`n")
}

# Tải một file, chỉ nhận khi đúng SHA-256 nhà phát hành công bố
function Get-Download([string] $Url, [string] $Name, [string] $Sha256) {
    if ($Sha256 -notmatch '^[0-9a-fA-F]{64}$') { throw "Không lấy được mã kiểm tra của $Name" }

    New-Item -ItemType Directory -Force $Downloads | Out-Null
    $file = Join-Path $Downloads $Name

    if ((Test-Path $file) -and (Get-FileHash $file -Algorithm SHA256).Hash -eq $Sha256) { return $file }

    Write-Host "    Đang tải $Name"
    $old = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    & $Curl -fL --retry 3 --connect-timeout 20 --progress-bar -o "$file.part" $Url | Out-Host
    $code = $LASTEXITCODE
    $ErrorActionPreference = $old

    if ($code -ne 0) { Remove-Item "$file.part" -ErrorAction SilentlyContinue; throw "Tải $Name bị lỗi (mã $code). Kiểm tra kết nối mạng hoặc tường lửa" }

    if ((Get-FileHash "$file.part" -Algorithm SHA256).Hash -ne $Sha256) {
        Remove-Item "$file.part"
        throw "File $Name tải về không khớp mã kiểm tra của nhà phát hành nên đã bỏ"
    }

    Move-Item "$file.part" $file -Force

    return $file
}

# Giải nén vào thư mục tạm rồi mới đổi tên: đứt giữa chừng thì lần sau không nhầm là đã cài xong
function Expand-Package([string] $Zip, [string] $Target, [int] $Strip) {
    $temp = "$Target.tmp"
    if (Test-Path $temp) { Remove-Item -Recurse -Force $temp }
    New-Item -ItemType Directory -Force $temp | Out-Null
    & $Tar -xf $Zip -C $temp --strip-components $Strip --exclude '*.pdb' --exclude '*.lib'
    if ($LASTEXITCODE -ne 0) { throw "Không giải nén được $Zip" }
    Move-Item $temp $Target
    Remove-Item $Zip
}

# ---------- PHP ----------

function Test-Php([string] $Exe) {
    if (-not (Test-Path $Exe)) { return $false }
    $info = Invoke-Helper $Exe @('check')

    return [bool] ($info -and [version] ($info.version -replace '[^\d.].*$', '') -ge [version] '8.4.0' -and $info.bits -eq 64 -and @($info.missing).Count -eq 0 -and $info.argon2id)
}

function Find-SystemPhp {
    $candidates = @(Get-Command php.exe -All -ErrorAction SilentlyContinue | ForEach-Object { $_.Source })
    $candidates += @(Get-ChildItem 'C:\wamp64\bin\php\php8.*\php.exe', 'C:\laragon\bin\php\php-8.*\php.exe', 'C:\xampp\php\php.exe', 'C:\php*\php.exe', "$env:USERPROFILE\.config\herd\bin\php8*\php.exe" -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending | ForEach-Object { $_.FullName })

    return $candidates | Select-Object -Unique | Where-Object { Test-Php $_ } | Select-Object -First 1
}

# php.ini của bản PHP riêng: ghi lại mỗi lần chạy vì đường dẫn tuyệt đối đổi theo chỗ đặt repo
function Write-PhpIni {
    $dir = Join-Path $Runtime 'php'
    $lines = @(
        "extension_dir = `"$dir\ext`"",
        'memory_limit = 512M', 'upload_max_filesize = 100M', 'post_max_size = 128M', 'max_execution_time = 300',
        'expose_php = Off', 'display_errors = Off', 'log_errors = On', 'variables_order = "EGPCS"', 'date.timezone = UTC',
        "curl.cainfo = `"$Runtime\cacert.pem`"", "openssl.cafile = `"$Runtime\cacert.pem`"",
        "error_log = `"$Runtime\php.log`"",
        'zend_extension = opcache', 'opcache.enable = 1'
    ) + ('curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_mysql', 'pdo_sqlite', 'sodium', 'sqlite3', 'zip' | ForEach-Object { "extension = $_" })
    [IO.File]::WriteAllLines((Join-Path $dir 'php.ini'), $lines)
}

function Get-Cacert {
    if (Test-Path "$Runtime\cacert.pem") { return }
    $sha = ((Get-Text 'https://curl.se/ca/cacert.pem.sha256') -split '\s+')[0]
    Move-Item (Get-Download 'https://curl.se/ca/cacert.pem' 'cacert.pem' $sha) "$Runtime\cacert.pem"
}

function Install-Php {
    $exe = Join-Path $Runtime 'php\php.exe'

    if (-not (Test-Path $exe)) {
        try {
            $release = (Get-Text 'https://downloads.php.net/~windows/releases/releases.json' | ConvertFrom-Json).'8.4'
            $build = $release.PSObject.Properties | Where-Object { $_.Name -match '^nts-vs\d+-x64$' } | Select-Object -First 1
            if (-not $build) { throw 'Trang PHP không còn bản 8.4 cho Windows 64-bit' }
            $zip = $build.Value.zip
            Expand-Package (Get-Download "https://downloads.php.net/~windows/releases/$($zip.path)" $zip.path $zip.sha256) (Join-Path $Runtime 'php') 0
        } catch { Stop-Setup "Không tự cài được PHP. $($_.Exception.Message)." $HelpPhp }
    }

    try { Get-Cacert } catch { Stop-Setup "Không tải được danh sách chứng chỉ HTTPS. $($_.Exception.Message)." @('Kiểm tra kết nối mạng rồi chạy lại install.bat') }

    Write-PhpIni

    if (-not (Test-Php $exe)) {
        if (-not (Test-Path "$env:SystemRoot\System32\vcruntime140_1.dll")) { Stop-Setup 'PHP chưa chạy được vì Windows thiếu thư viện Visual C++.' $HelpVc }
        Stop-Setup 'PHP đã tải về nhưng không chạy được trên máy này.' $HelpPhp
    }

    return $exe
}

# Tham số cho PHP có sẵn trên máy: không sửa php.ini của người dùng
function Get-PhpServerOptions([string] $Php) {
    if ($Php.StartsWith($Runtime)) { return @() }
    $options = @('-d', 'upload_max_filesize=100M', '-d', 'post_max_size=128M', '-d', 'memory_limit=512M', '-d', 'variables_order=EGPCS',
        '-d', 'log_errors=1', '-d', "`"error_log=$Runtime\php.log`"")
    if (Test-Path "$Runtime\cacert.pem") { $options += @('-d', "`"curl.cainfo=$Runtime\cacert.pem`"", '-d', "`"openssl.cafile=$Runtime\cacert.pem`"") }

    return $options
}

function Resolve-Php {
    $private = Join-Path $Runtime 'php\php.exe'
    if (Test-Path $private) { $exe = Install-Php; Write-Ok "Dùng PHP trong .runtime"; return $exe }

    $exe = if ($Portable) { $null } else { Find-SystemPhp }
    if (-not $exe) { Write-Note 'Máy chưa có PHP 8.4 đủ extension: tải bản chính thức (khoảng 34 MB)'; $exe = Install-Php; Write-Ok 'Đã cài PHP vào .runtime'; return $exe }

    Write-Ok "Dùng PHP có sẵn: $exe"
    # PHP có sẵn mà chưa khai chứng chỉ thì app không gọi được GitHub, Telegram…
    $info = Invoke-Helper $exe @('check')
    if (-not $info.cainfo -or -not (Test-Path $info.cainfo)) {
        try { Get-Cacert } catch { Stop-Setup "Không tải được danh sách chứng chỉ HTTPS. $($_.Exception.Message)." @('Kiểm tra kết nối mạng rồi chạy lại install.bat') }
    }

    return $exe
}

# ---------- Composer, Node ----------

function Resolve-Composer {
    $phar = Join-Path $Runtime 'composer.phar'
    if (Test-Path $phar) { return $phar }

    foreach ($command in @(Get-Command composer.bat -All -ErrorAction SilentlyContinue)) {
        $near = Join-Path (Split-Path $command.Source) 'composer.phar'
        if (Test-Path $near) { Write-Ok "Dùng Composer có sẵn: $near"; return $near }
    }

    try {
        $sha = ((Get-Text 'https://getcomposer.org/download/latest-stable/composer.phar.sha256sum') -split '\s+')[0]
        Move-Item (Get-Download 'https://getcomposer.org/download/latest-stable/composer.phar' 'composer.phar' $sha) $phar
    } catch { Stop-Setup "Không tải được Composer. $($_.Exception.Message)." @('Tự cài Composer: https://getcomposer.org/download/', 'Mở cửa sổ mới rồi chạy lại install.bat') }
    Write-Ok 'Đã tải Composer vào .runtime'

    return $phar
}

# Bản Node mà công cụ build giao diện (vite-plus) chạy được: 22.18+, 24.11+ hoặc 26+
function Test-Node([string] $Exe) {
    if (-not (Test-Path $Exe) -or -not (Test-Path (Join-Path (Split-Path $Exe) 'node_modules\npm\bin\npm-cli.js'))) { return $false }
    try { $v = [version] ((& $Exe -v) -replace '^v', '') } catch { return $false }

    return ($v.Major -eq 22 -and $v.Minor -ge 18) -or ($v.Major -eq 24 -and $v.Minor -ge 11) -or $v.Major -ge 26
}

function Resolve-Node {
    $private = Join-Path $Runtime 'node\node.exe'
    if (Test-Node $private) { Write-Ok 'Dùng Node.js trong .runtime'; return $private }

    $system = @(Get-Command node.exe -All -ErrorAction SilentlyContinue | ForEach-Object { $_.Source }) | Where-Object { Test-Node $_ } | Select-Object -First 1
    if ($system) { Write-Ok "Dùng Node.js có sẵn: $system"; return $system }

    Write-Note 'Máy chưa có Node.js phù hợp: tải bản chính thức (khoảng 35 MB), chỉ dùng để dựng giao diện'
    try {
        $line = (Get-Text 'https://nodejs.org/dist/latest-v24.x/SHASUMS256.txt') -split "`n" | Where-Object { $_ -match '\snode-v24[\d.]+-win-x64\.zip\s*$' } | Select-Object -First 1
        $sha, $name = "$line".Trim() -split '\s+'
        if (-not $name) { throw 'Trang Node.js không có bản 24 cho Windows 64-bit' }
        Expand-Package (Get-Download "https://nodejs.org/dist/latest-v24.x/$name" $name $sha) (Join-Path $Runtime 'node') 1
        if (-not (Test-Node $private)) { throw 'Node.js đã tải về nhưng không chạy được' }
    } catch { Stop-Setup "Không tự cài được Node.js. $($_.Exception.Message)." @('Tự cài Node.js bản LTS: https://nodejs.org/', 'Mở cửa sổ mới rồi chạy lại install.bat') }
    Write-Ok 'Đã cài Node.js vào .runtime'

    return $private
}

# ---------- Cơ sở dữ liệu ----------

# Chỉ thử tài khoản mặc định của WAMP, XAMPP, Laragon: root không mật khẩu. Không dò mật khẩu.
function Find-SystemDatabase([string] $Php) {
    if (-not (Test-Port 3306)) { return $null }
    $env:TM_DB_PASSWORD = ''
    $probe = Invoke-Helper $Php @('db-probe', '127.0.0.1', '3306', 'root')
    if ($probe -and $probe.ok) { return $probe.version }

    Write-Note 'Có MySQL đang chạy ở cổng 3306 nhưng không dùng được (đặt mật khẩu root hoặc bản quá cũ): cài bản riêng, không đụng tới nó'

    return $null
}

function Install-MariaDb {
    if (Test-Path "$Runtime\mariadb\bin\mariadbd.exe") { return }

    Write-Note 'Tải MariaDB, bản tương thích MySQL (khoảng 97 MB)'
    try {
        $releases = (Get-Text 'https://downloads.mariadb.org/rest-api/mariadb/11.4/latest/' | ConvertFrom-Json).releases
        $file = @($releases.PSObject.Properties)[0].Value.files | Where-Object { $_.file_name -match '^mariadb-[\d.]+-winx64\.zip$' } | Select-Object -First 1
        if (-not $file) { throw 'Trang MariaDB không có bản 11.4 cho Windows 64-bit' }
        Expand-Package (Get-Download ($file.file_download_url -replace '^http:', 'https:') $file.file_name $file.checksum.sha256sum) (Join-Path $Runtime 'mariadb') 1
    } catch { Stop-Setup "Không tự cài được cơ sở dữ liệu. $($_.Exception.Message)." $HelpDb }
}

function Get-OwnProcess([string] $Name, [string] $Needle) {
    return @(Get-CimInstance Win32_Process -Filter "Name = '$Name'" | Where-Object { $_.CommandLine -and $_.CommandLine.IndexOf($Needle, [StringComparison]::OrdinalIgnoreCase) -ge 0 })
}

# Cổng đang do phần mềm khác (hoặc một bản TestManagement khác) giữ. PHP trên Windows cho hai tiến trình nghe chung một
# cổng mà không báo lỗi, nên phải xem đúng tiến trình.
function Test-PortTaken([int] $Port, $Own) {
    $ids = @($Own | ForEach-Object { [int] $_.ProcessId })
    $owners = @(Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue | ForEach-Object { [int] $_.OwningProcess })

    return @($owners | Where-Object { $ids -notcontains $_ }).Count -gt 0
}

function Wait-Database([string] $Php, [int] $Port, [int] $Seconds) {
    for ($i = 0; $i -lt $Seconds * 2; $i++) {
        $probe = Invoke-Helper $Php @('db-probe', '127.0.0.1', "$Port", 'root')
        if ($probe -and $probe.ok) { return $true }
        Start-Sleep -Milliseconds 500
    }

    return $false
}

function Start-MariaDb([string] $Php, $Values) {
    $env:TM_DB_PASSWORD = "$($Values.DB_PASSWORD)"
    $port = [int] $Values.DB_PORT

    for ($try = 0; $try -lt 3; $try++) {
        if (@(Get-OwnProcess 'mariadbd.exe' $DataDir).Count -eq 0) {
            if (Test-Port $port) {
                $port = Get-FreePort ($port + 1 + (Get-Random -Maximum 20))
                Set-EnvValues $Php @{ DB_PORT = "$port" }
            }

            Start-Process "$Runtime\mariadb\bin\mariadbd.exe" -WindowStyle Hidden -ArgumentList @(
                '--no-defaults', "`"--datadir=$DataDir`"", "`"--log-error=$Runtime\mariadb.log`"", "--port=$port", '--bind-address=127.0.0.1',
                '--character-set-server=utf8mb4', '--collation-server=utf8mb4_unicode_ci', '--max-allowed-packet=64M', '--innodb-buffer-pool-size=256M')
        }

        # trả lời được mà không phải tiến trình của mình: cổng vừa bị lấy, đổi cổng rồi bật lại
        $ready = Wait-Database $Php $port 30
        $own = @(Get-OwnProcess 'mariadbd.exe' $DataDir)
        if ($ready -and $own.Count -gt 0 -and -not (Test-PortTaken $port $own)) { return }
        if ($own.Count -gt 0) { break }
    }

    Stop-Setup 'Cơ sở dữ liệu không khởi động được.' (@("Xem lỗi trong $Runtime\mariadb.log") + $HelpDb)
}

# Chọn hoặc dựng cơ sở dữ liệu, ghi vào .env. Chạy lại thì dùng đúng cái lần trước.
function Install-Database([string] $Php) {
    $state = Get-State
    $values = Invoke-Helper $Php @('env-get', $EnvPath)

    if (-not $state.database) {
        $version = if ($Portable) { $null } else { Find-SystemDatabase $Php }

        if ($version) {
            $made = Invoke-Helper $Php @('db-create', '127.0.0.1', '3306', 'root', 'testmanagement')
            if (-not $made -or -not $made.ok) { Stop-Setup "Không tạo được database trên MySQL có sẵn. $($made.error)" $HelpDb }
            Set-EnvValues $Php @{ DB_HOST = '127.0.0.1'; DB_PORT = '3306'; DB_DATABASE = $made.database; DB_USERNAME = 'root'; DB_PASSWORD = '' }
            Set-State @{ database = 'system' }
            Write-Ok "Dùng MySQL có sẵn ($version), đã tạo database $($made.database)"

            return
        }

        Install-MariaDb

        # mật khẩu ghi vào .env trước khi dựng: đứt giữa chừng thì chạy lại vẫn vào được
        if (-not $values.DB_PASSWORD) {
            $bytes = New-Object byte[] 24
            [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
            Set-EnvValues $Php @{
                DB_HOST = '127.0.0.1'; DB_PORT = "$(Get-FreePort 3307)"; DB_DATABASE = 'testmanagement'; DB_USERNAME = 'root'
                DB_PASSWORD = (($bytes | ForEach-Object { $_.ToString('x2') }) -join '')
            }
            $values = Invoke-Helper $Php @('env-get', $EnvPath)
        }

        if (-not (Test-Path "$DataDir\mysql")) {
            if (-not (Invoke-Tool "$Runtime\mariadb\bin\mariadb-install-db.exe" @("--datadir=$DataDir", "--password=$($values.DB_PASSWORD)", '--silent'))) {
                if (-not (Test-Path "$env:SystemRoot\System32\vcruntime140_1.dll")) { Stop-Setup 'Cơ sở dữ liệu chưa chạy được vì Windows thiếu thư viện Visual C++.' $HelpVc }
                Stop-Setup 'Không dựng được cơ sở dữ liệu.' $HelpDb
            }
        }

        Start-MariaDb $Php $values
        $values = Invoke-Helper $Php @('env-get', $EnvPath)
        $made = Invoke-Helper $Php @('db-create', '127.0.0.1', $values.DB_PORT, 'root', 'testmanagement')
        if (-not $made -or -not $made.ok) { Stop-Setup "Không tạo được database. $($made.error)" $HelpDb }
        Set-EnvValues $Php @{ DB_DATABASE = $made.database }
        Set-State @{ database = 'private' }
        Write-Ok "Đã dựng cơ sở dữ liệu riêng ở cổng $($values.DB_PORT), dữ liệu nằm trong .runtime\data"

        return
    }

    Start-Database $Php
    Write-Ok 'Dùng cơ sở dữ liệu của lần cài trước'
}

function Start-Database([string] $Php) {
    $values = Invoke-Helper $Php @('env-get', $EnvPath)
    if ((Get-State).database -eq 'private') { Start-MariaDb $Php $values; return }

    $env:TM_DB_PASSWORD = "$($values.DB_PASSWORD)"
    $probe = Invoke-Helper $Php @('db-probe', $values.DB_HOST, $values.DB_PORT, $values.DB_USERNAME)
    if (-not $probe -or -not $probe.ok) {
        Stop-Setup "Chưa kết nối được MySQL ở $($values.DB_HOST):$($values.DB_PORT)." @('Bản cài này dùng MySQL có sẵn trên máy: bật WAMP, XAMPP, Laragon hoặc dịch vụ MySQL lên rồi chạy lại', "Đã đổi mật khẩu MySQL thì sửa DB_PASSWORD trong $EnvPath")
    }
}

# ---------- Web ----------

function Start-Web([string] $Php) {
    $values = Invoke-Helper $Php @('env-get', $EnvPath)
    $port = ([Uri] $values.APP_URL).Port
    $code = '000'
    $launches = 0

    for ($i = 0; $i -lt 60; $i++) {
        # chưa có tiến trình của chính thư mục này: cổng có thể vừa bị phần mềm khác lấy, chọn cổng khác rồi bật lại
        if (@(Get-OwnProcess 'php.exe' $Router).Count -eq 0) {
            if (++$launches -gt 5) { break } # PHP bật lên là thoát: báo lỗi, không thử mãi
            if (Test-Port $port) {
                $port = Get-FreePort ($port + 1)
                if ($launches -gt 1) { $port = Get-FreePort ($port + (Get-Random -Maximum 20)) }
                Set-EnvValues $Php @{ APP_URL = "http://127.0.0.1:$port" }
            }

            $env:XDEBUG_MODE = 'off' # Xdebug của WAMP làm app chậm nhiều lần
            # Các tiến trình PHP trên Windows dùng chung vùng nhớ opcache; tiến trình sau không gắn được vào (ASLR) thì PHP tự
            # thoát. Mỗi bản cài một vùng riêng; vẫn hỏng hai lần thì chạy không opcache, chậm hơn nhưng chắc chắn lên.
            $arguments = @(Get-PhpServerOptions $Php) + @('-d', "opcache.cache_id=tm$(('{0:x}' -f $Root.ToLower().GetHashCode()))")
            if ($launches -gt 2) { $arguments += @('-d', 'opcache.enable=0') }
            $arguments += @('-S', "127.0.0.1:$port", "`"$Router`"")
            Start-Process $Php -WindowStyle Hidden -WorkingDirectory (Join-Path $Root 'public') -ArgumentList $arguments
            Start-Sleep -Milliseconds 800

            continue
        }

        if (Test-PortTaken $port (Get-OwnProcess 'php.exe' $Router)) { Stop-Web; continue }

        $url = "http://127.0.0.1:$port"
        $code = & $Curl -s -o NUL -m 20 -w '%{http_code}' "$url/login"

        if ($code -eq '200' -or $code -eq '302') {
            Write-Host ''
            Write-Host "TestManagement đang chạy: $url" -ForegroundColor Green
            Write-Host 'Tắt: chạy stop.bat. Mở lại: chạy start.bat.'
            if (-not $NoBrowser) { Start-Process $url }

            return
        }

        Start-Sleep -Milliseconds 500
    }

    Stop-Setup "Web không trả lời đúng ở cổng $port (mã $code)." @("Xem lỗi trong $Runtime\php.log và $Root\storage\logs", 'Chạy stop.bat rồi start.bat lại')
}

# ---------- Việc chạy nền ----------

# Không có tiến trình này thì trình duyệt phải gọi việc nền qua chính web, mà php -S chỉ phục vụ một yêu cầu mỗi lúc: đang tải
# kết quả GitHub thì mọi trang đứng chờ. Không bật được cũng không sao, trình duyệt lại làm thay.
function Start-Worker([string] $Php) {
    if (@(Get-OwnProcess 'php.exe' $WorkerCommand).Count -gt 0) { return }

    # schedule:work gọi PHP con mỗi phút, tuỳ chọn -d không truyền xuống được: đưa qua thư mục ini phụ
    $ini = "$Runtime\worker-ini"
    New-Item -ItemType Directory -Force $ini | Out-Null
    $options = @(Get-PhpServerOptions $Php | Where-Object { $_ -ne '-d' } | ForEach-Object { $_.Trim('"') -replace '^([^=]+)=(.*)$', '$1="$2"' })
    [IO.File]::WriteAllLines("$ini\worker.ini", [string[]] $options)

    $env:XDEBUG_MODE = 'off'
    $env:PHP_INI_SCAN_DIR = $ini
    try { Start-Process $Php -WindowStyle Hidden -WorkingDirectory $Root -ArgumentList $WorkerCommand }
    catch { Write-Note 'Không bật được việc chạy nền riêng; phần mềm vẫn dùng được, việc nền chạy khi có người mở trình duyệt.' }
    finally { $env:PHP_INI_SCAN_DIR = $null }
}

function Stop-Worker {
    Get-OwnProcess 'php.exe' $WorkerCommand | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
}

function Stop-Web {
    Get-OwnProcess 'php.exe' $Router | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
}

# ---------- Ba lệnh ----------

function Test-OwnEnv { return (Test-Path $EnvPath) -and [IO.File]::ReadAllText($EnvPath) -match '(?m)^APP_LOCAL_SETUP=true\s*$' }

function Get-InstalledPhp {
    $php = (Get-State).php
    if (-not (Test-OwnEnv) -or -not $php -or -not (Test-Path $Router)) { Stop-Setup 'Chưa cài xong.' @('Chạy install.bat trước') }
    if ("$php".StartsWith('.runtime')) { $php = Join-Path $Root $php; Write-PhpIni }
    if (-not (Test-Php $php)) { Stop-Setup "Không chạy được PHP đã dùng lúc cài: $php" @('PHP này đã bị gỡ hoặc đổi phiên bản: chạy lại install.bat, dữ liệu được giữ nguyên') }

    return $php
}

function Invoke-Install {
    Write-Host 'CÀI ĐẶT TESTMANAGEMENT' -ForegroundColor Cyan
    Write-Host "Thư mục: $Root"

    Write-Step '1/6 Kiểm tra máy'
    if (-not [Environment]::Is64BitOperatingSystem) { Stop-Setup 'Cần Windows 64-bit.' }
    if (-not (Test-Path $Curl) -or -not (Test-Path $Tar)) { Stop-Setup 'Cần Windows 10 bản 1803 trở lên hoặc Windows 11.' }
    if ($Root -match '[^\x20-\x7E]' -or $Root -match '[%!&^;"'']') { Stop-Setup 'Đường dẫn thư mục có dấu tiếng Việt hoặc ký tự đặc biệt, cơ sở dữ liệu không chạy được ở đó.' @('Chuyển thư mục sang chỗ khác, ví dụ D:\TestManagement, rồi chạy lại install.bat') }
    if ((Test-Path $EnvPath) -and -not (Test-OwnEnv)) {
        Stop-Setup 'Thư mục này đã có file .env của một cách cài khác nên bộ cài không đụng vào.' @('Muốn cài bản mới: clone repo ra một thư mục khác rồi chạy install.bat ở đó', 'Đang là máy phát triển: dùng composer setup như trong README')
    }
    try { New-Item -ItemType Directory -Force $Runtime | Out-Null; [IO.File]::WriteAllText("$Runtime\.write-test", ''); Remove-Item "$Runtime\.write-test" }
    catch { Stop-Setup 'Không ghi được vào thư mục này.' @('Chuyển thư mục ra ngoài Program Files, ví dụ D:\TestManagement') }
    $free = (New-Object IO.DriveInfo ([IO.Path]::GetPathRoot($Root))).AvailableFreeSpace
    if ($free -lt 2GB) { Stop-Setup "Ổ đĩa còn $([math]::Round($free / 1GB, 1)) GB, cần ít nhất 2 GB." }
    Write-Ok 'Đạt'

    # PHPRC, PHP_INI_SCAN_DIR của máy có thể kéo php.ini khác vào
    $env:PHPRC = $null; $env:PHP_INI_SCAN_DIR = $null; $env:XDEBUG_MODE = 'off'

    Write-Step '2/6 PHP, Composer, Node.js'
    $php = Resolve-Php
    $composer = Resolve-Composer
    $node = Resolve-Node
    Set-State @{ php = $(if ($php.StartsWith($Runtime)) { $php.Substring($Root.Length + 1) } else { $php }) }
    $env:Path = "$(Split-Path $php);$(Split-Path $node);$env:Path"

    Write-Step '3/6 Cơ sở dữ liệu'
    if (-not (Test-Path $EnvPath)) {
        $key = New-Object byte[] 32
        [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($key)
        Copy-Item (Join-Path $Root '.env.install') $EnvPath
        Set-EnvValues $php @{ APP_KEY = "base64:$([Convert]::ToBase64String($key))"; APP_URL = "http://127.0.0.1:$(Get-FreePort 8000)"; APP_LOCAL_SETUP = 'true' }
    }
    Install-Database $php

    Push-Location $Root
    try {
        Write-Step '4/6 Thư viện PHP'
        $network = @('Kiểm tra kết nối mạng rồi chạy lại install.bat, bộ cài làm tiếp từ chỗ dở')
        if (-not (Invoke-Tool $php @($composer, 'install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress', '--prefer-dist'))) { Stop-Setup 'Composer báo lỗi (xem các dòng phía trên).' $network }

        Write-Step '5/6 Giao diện (lần đầu mất vài phút)'
        $npm = Join-Path (Split-Path $node) 'node_modules\npm\bin\npm-cli.js'
        $lock = (Get-FileHash 'package-lock.json' -Algorithm SHA256).Hash
        if ((Get-State).npm -ne $lock -or -not (Test-Path 'node_modules')) {
            if (-not (Invoke-Tool $node @($npm, 'ci', '--no-audit', '--no-fund', '--loglevel=error'))) { Stop-Setup 'npm báo lỗi (xem các dòng phía trên).' $network }
            Set-State @{ npm = $lock }
        }
        if (-not (Invoke-Tool $node @($npm, 'run', 'build', '--silent'))) { Stop-Setup 'Không dựng được giao diện (xem các dòng phía trên).' $network }

        Write-Step '6/6 Khởi động'
        # đã cài từ trước (cập nhật bản mới): thêm bảng, cột mới. Lần đầu thì trang cài đặt tự tạo bảng
        if ((Invoke-Helper $php @('env-get', $EnvPath)).APP_INSTALLER -ne 'true') {
            if (-not (Invoke-Tool $php @('artisan', 'migrate', '--force'))) { Stop-Setup 'Không cập nhật được cơ sở dữ liệu (xem các dòng phía trên).' }
        }
    } finally { Pop-Location }

    Stop-Worker
    Stop-Web # đang chạy bản cũ thì bật lại bằng mã mới
    Start-Worker $php
    Start-Web $php

    if ((Invoke-Helper $php @('env-get', $EnvPath)).APP_INSTALLER -eq 'true') { Write-Host 'Bước cuối: tạo tài khoản Admin trên trang vừa mở.' -ForegroundColor Yellow }
}

switch ($Action) {
    'install' { Invoke-Install }
    'start' {
        $env:PHPRC = $null; $env:PHP_INI_SCAN_DIR = $null
        $php = Get-InstalledPhp
        Start-Database $php
        Start-Worker $php
        Start-Web $php
    }
    'stop' {
        Stop-Worker
        Stop-Web

        if (@(Get-OwnProcess 'mariadbd.exe' $DataDir).Count -gt 0) {
            $values = Invoke-Helper (Get-InstalledPhp) @('env-get', $EnvPath)
            $env:MYSQL_PWD = $values.DB_PASSWORD
            [void] (Invoke-Tool "$Runtime\mariadb\bin\mariadb-admin.exe" @('--no-defaults', '-h', '127.0.0.1', '-P', $values.DB_PORT, '-u', 'root', 'shutdown'))
            for ($i = 0; $i -lt 60 -and @(Get-OwnProcess 'mariadbd.exe' $DataDir).Count -gt 0; $i++) { Start-Sleep -Milliseconds 500 }
            # không ép tắt: đang ghi dở mà bị ngắt có thể hỏng dữ liệu
            if (@(Get-OwnProcess 'mariadbd.exe' $DataDir).Count -gt 0) { Stop-Setup 'Cơ sở dữ liệu chưa tắt xong.' @('Chờ một lát rồi chạy lại stop.bat') }
        }

        Write-Host 'Đã tắt TestManagement. Dữ liệu được giữ nguyên.' -ForegroundColor Green
    }
}
