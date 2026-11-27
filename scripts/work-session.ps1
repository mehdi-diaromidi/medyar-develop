# Plays a short, natural coding session for a screen recording (about a minute).
# PowerShell + VS Code + Firefox only. Files are created inside <project>\workspace-loyalty\.
#
# 1. Open VS Code on the project, Firefox on the patient loyalty page (mns_page=loyalty) and your Git Bash window.
#    Window order (Alt+Tab list): VS Code first, Firefox second, Git Bash third. Open Git Bash in the project folder.
# 2. Run this from a SEPARATE PowerShell window (not the VS Code terminal) so nothing about it is visible:
#       powershell -ExecutionPolicy Bypass -File scripts\work-session.ps1
# 3. When the 10-second countdown starts, start the recording and click into VS Code. Do not touch the keyboard/mouse.
# Remove everything afterwards:   powershell -ExecutionPolicy Bypass -File scripts\work-session.ps1 -Cleanup
#
# Options: -Speed 1.5 (faster) | 1.0 (slower) | -NoTypos | -NoGui (files only, for testing)
param(
	[double]$Speed = 1.05,
	[switch]$Cleanup,
	[switch]$NoTypos,
	[switch]$NoGui
)

$root = Split-Path -Parent $PSScriptRoot
$dir = Join-Path $root 'workspace-loyalty'
$utf8 = New-Object System.Text.UTF8Encoding($false)

if ($Cleanup) {
	if (Test-Path $dir) { Remove-Item -Recurse -Force $dir; Write-Host "Removed $dir" } else { Write-Host 'Nothing to remove.' }
	return
}
if ($Speed -lt 0.1) { $Speed = 0.1 }

if (-not $NoGui) {
	Add-Type -AssemblyName System.Windows.Forms
	Add-Type @'
using System; using System.Text; using System.Runtime.InteropServices;
public class Fg {
	[DllImport("user32.dll")] static extern IntPtr GetForegroundWindow();
	[DllImport("user32.dll")] static extern int GetWindowText(IntPtr h, StringBuilder s, int n);
	public static string Title() { var s = new StringBuilder(256); GetWindowText(GetForegroundWindow(), s, 256); return s.ToString(); }
}
'@
	Add-Type @'
using System.Runtime.InteropServices;
public class Kb { [DllImport("user32.dll")] public static extern void keybd_event(byte vk, byte scan, uint flags, int extra); }
'@
	$shell = New-Object -ComObject WScript.Shell
}

function Wait-Ms([double]$ms) { Start-Sleep -Milliseconds ([int]([Math]::Max(1, $ms / $Speed))) }
function Rand([double]$a, [double]$b) { return $a + (Get-Random -Minimum 0 -Maximum 1000) / 1000 * ($b - $a) }
function Chance([int]$perThousand) { return (Get-Random -Minimum 0 -Maximum 1000) -lt $perThousand }
$near = 'qwertyuiop asdfghjkl zxcvbnm'

function Save-File($path, [string]$content) {
	[IO.File]::WriteAllText($path, $content.Replace("`r`n", "`n").Replace("`n", "`r`n"), $utf8)
}
function Run-Code([string[]]$a) {
	if ($NoGui) { return }
	Start-Process -FilePath 'code' -ArgumentList $a -WindowStyle Hidden | Out-Null
}
function Open-File($path) { Run-Code @('-r', ('"' + $path + '"')) }
# Scrolls the editor down to the newest line.
function Follow($path, [string]$text) {
	$n = ($text -split "`n").Count
	if ($n -gt 14) { Run-Code @('-r', '-g', ('"' + $path + ':' + $n + '"')) }
}
function Focus-Window([string]$title) {
	if ($NoGui) { return $true }
	return $shell.AppActivate($title)
}
function Send([string]$keys) { if (-not $NoGui) { [System.Windows.Forms.SendKeys]::SendWait($keys) } }
function Escape-Keys([string]$s) {
	$sb = New-Object System.Text.StringBuilder
	foreach ($c in $s.ToCharArray()) {
		if ('+^%~(){}[]'.Contains([string]$c)) { [void]$sb.Append('{' + $c + '}') } else { [void]$sb.Append($c) }
	}
	return $sb.ToString()
}
# Holds Alt and taps Tab N times (1 = previous window, 2 = the third one), like a person.
function Alt-Tab([int]$times = 1) {
	if ($NoGui) { return }
	[Kb]::keybd_event(0x12, 0, 0, 0); Start-Sleep -Milliseconds 250
	for ($n = 0; $n -lt $times; $n++) {
		[Kb]::keybd_event(0x09, 0, 0, 0); Start-Sleep -Milliseconds 60
		[Kb]::keybd_event(0x09, 0, 2, 0); Start-Sleep -Milliseconds 420
	}
	[Kb]::keybd_event(0x12, 0, 2, 0)
	Start-Sleep -Milliseconds 700
}
function Type-Keys([string]$s) {
	foreach ($c in $s.ToCharArray()) { Send (Escape-Keys ([string]$c)); Wait-Ms (Rand 70 170); if (Chance 60) { Wait-Ms (Rand 200 500) } }
}
# Puts text on the clipboard and pastes it in one go (focused window).
function Paste-Keys([string]$s) {
	if ($NoGui) { return }
	Set-Clipboard -Value $s
	Wait-Ms 500
	Send '^v'
	Wait-Ms 700
}

function Type-Into($path, [string]$text) {
	$text = $text -replace "`r`n", "`n"
	$buf = New-Object System.Text.StringBuilder
	if (Test-Path $path) { [void]$buf.Append(([IO.File]::ReadAllText($path)).Replace("`r`n", "`n")) }
	for ($i = 0; $i -lt $text.Length; $i++) {
		$ch = [string]$text[$i]
		if (-not $NoTypos -and $ch -match '[a-zA-Z]' -and (Chance 18)) {
			$k = $near.IndexOf($ch.ToLower())
			if ($k -ge 0) {
				$j = [Math]::Min($near.Length - 1, [Math]::Max(0, $k + $(if (Chance 500) { -1 } else { 1 })))
				if ($near[$j] -ne ' ') {
					[void]$buf.Append($near[$j]); Save-File $path $buf.ToString(); Wait-Ms (Rand 250 450)
					$buf.Length = $buf.Length - 1; Save-File $path $buf.ToString(); Wait-Ms (Rand 60 110)
				}
			}
		}
		[void]$buf.Append($ch); Save-File $path $buf.ToString()
		$d = Rand 22 62
		if ($ch -eq ' ') { $d += Rand 0 40 }
		if ($ch -match '[(){};,.>]') { $d += Rand 15 70 }
		if ($ch -eq "`n") {
			Follow $path $buf.ToString()
			$d = Rand 180 420
			if ($i + 1 -lt $text.Length -and $text[$i + 1] -eq "`n") { $d += Rand 250 600 }
		}
		if (Chance 14) { $d += Rand 300 800 }
		Wait-Ms $d
	}
}
function Paste-Into($path, [string]$text) {
	Wait-Ms 600
	$old = ''
	if (Test-Path $path) { $old = ([IO.File]::ReadAllText($path)).Replace("`r`n", "`n") }
	$new = $old + ($text -replace "`r`n", "`n")
	Save-File $path $new
	Follow $path $new
	Wait-Ms 900
}
function Backspace-In($path, [int]$count) {
	$s = ([IO.File]::ReadAllText($path)).Replace("`r`n", "`n")
	for ($n = 0; $n -lt $count; $n++) {
		$s = $s.Substring(0, $s.Length - 1); Save-File $path $s; Wait-Ms (Rand 30 60)
	}
	Wait-Ms 350
}

# Alt+Tab to Firefox, run two small expressions in the console, come back.
function Check-Browser {
	if ($NoGui) { return }
	Alt-Tab 1
	Wait-Ms 1200
	Send '^+k'; Wait-Ms 1600
	Type-Keys "[...document.querySelectorAll('"
	Paste-Keys '.mns-loy__stamp.is-filled'
	Type-Keys "')].length"
	Wait-Ms 600
	Send '{ENTER}'; Wait-Ms 3800
	Type-Keys "document.querySelector('"
	Paste-Keys '.mns-loy__coupon-code'
	Type-Keys "').textContent"
	Wait-Ms 500
	Send '{ENTER}'; Wait-Ms 4200
	Send '{F12}'; Wait-Ms 900
	Alt-Tab 1
}
# Alt + two Tabs lands on the Git Bash window that is already open; types a real read-only command.
function Git-Terminal([string]$cmd) {
	if ($NoGui) { return }
	Alt-Tab 2
	Wait-Ms 1000
	Type-Keys $cmd
	Wait-Ms 500
	Send '{ENTER}'
	Wait-Ms 3000
}

# ---------- files ----------
New-Item -ItemType Directory -Force -Path $dir | Out-Null
$helper = Join-Path $dir 'class-loyalty-helper.php'
$main = Join-Path $dir 'loyalty-functions.php'

Save-File $helper @'
<?php
/**
 * Small helpers shared by the loyalty card pages.
 */
class MNS_Loyalty_Helper {

	/** Stamps needed for one reward. */
	const GOAL = 5;

	/**
	 * Counts stamps from completed orders only.
	 */
	public static function count_stamps( array $orders ): int {
		$done = array_filter(
			$orders,
			static function ( $order ) {
				return 'completed' === ( $order['status'] ?? '' );
			}
		);

		return count( $done );
	}

	/**
	 * Share of the card that is already filled (0-100).
	 */
	public static function progress_percent( int $stamps ): int {
		return (int) round( ( $stamps % self::GOAL ) / self::GOAL * 100 );
	}
}
'@
Save-File $main "<?php`n/**`n * Loyalty card functions for the patient panel.`n */`n`n"

if (-not $NoGui) {
	Write-Host 'Starting in 10 seconds: start recording and click into VS Code.'
	for ($s = 10; $s -gt 0; $s--) { Start-Sleep -Seconds 1 }
}

# read the helper first
Open-File $helper
Wait-Ms 4500

# new function
Open-File $main
Wait-Ms 1500
Type-Into $main @'
/**
 * Stamps still missing before the next discount code.
 *
 * @param array $orders Orders of one patient.
 * @return int
 */
function mns_loyalty_stamps_left( array $orders ): int {
	$stamps = MNS_Loyalty_Helper::count_stamps( $orders );
'@
Wait-Ms 700

Paste-Into $main @'

	// A full card shows as 0 left, not 5.
	$in_card = $stamps % MNS_Loyalty_Helper::GOAL;
	if ( 0 === $stamps ) {
		return MNS_Loyalty_Helper::GOAL;
	}
'@

# quick look at the page in the browser
Check-Browser

# changes his mind about the last condition
Type-Into $main "`n`n`t// "
Type-Into $main 'a card that is exactly full needs a fresh start'
Wait-Ms 700
Backspace-In $main 50
Type-Into $main "if ( 0 === `$in_card ) {`n`t`treturn MNS_Loyalty_Helper::GOAL;`n`t}"

# check the other file
Open-File $helper
Wait-Ms 3500
Open-File $main
Wait-Ms 1200

Type-Into $main @'


	return MNS_Loyalty_Helper::GOAL - $in_card;
}
'@
Wait-Ms 900
Git-Terminal 'git status --short'
