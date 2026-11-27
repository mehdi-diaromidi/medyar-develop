# Types code into a file like a person would (for screen recordings). Needs only PowerShell.
# Open the target file in VS Code first: it refreshes live as text appears.
#
#   powershell -ExecutionPolicy Bypass -File scripts\human-type.ps1 -Target demo.php
#   powershell -ExecutionPolicy Bypass -File scripts\human-type.ps1 -Target demo.php -Source my-function.php -Speed 1.5
#
# -Speed 2 = twice as fast (0.5 = slower).  -NoTypos = never make mistakes.  Ctrl+C stops; what was typed stays saved.
param(
	[Parameter(Mandatory = $true)][string]$Target,
	[string]$Source = '',
	[double]$Speed = 1,
	[switch]$NoTypos
)

$demo = @'
<?php
/**
 * Returns the loyalty stamps a patient still needs for the next discount.
 *
 * @param int $completed Completed services.
 * @param int $goal      Stamps required for a reward (default 5).
 * @return int
 */
function mns_stamps_left( int $completed, int $goal = 5 ): int {
	if ( $goal < 1 ) {
		return 0;
	}

	$in_card = $completed % $goal;

	return 0 === $in_card ? $goal : $goal - $in_card;
}
'@

if ($Source -ne '') { $text = [IO.File]::ReadAllText((Resolve-Path $Source)) } else { $text = $demo }
$text = $text -replace "`r`n", "`n"
if ($Speed -lt 0.1) { $Speed = 0.1 }
$utf8 = New-Object System.Text.UTF8Encoding($false)
$path = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($Target)
New-Item -ItemType Directory -Force -Path (Split-Path $path) | Out-Null

function Wait-Ms([double]$ms) { Start-Sleep -Milliseconds ([int]($ms / $Speed)) }
function Rand([double]$a, [double]$b) { return $a + (Get-Random -Minimum 0 -Maximum 1000) / 1000 * ($b - $a) }

$out = New-Object System.Text.StringBuilder
function Save { [IO.File]::WriteAllText($path, $out.ToString().Replace("`n", "`r`n"), $utf8) }
Save
Write-Host "Typing into: $path"
$codeCmd = Get-Command code -ErrorAction SilentlyContinue
if ($codeCmd) { & code -r $path } else { Write-Host "(VS Code 'code' command not found: open the file above yourself)" }
Wait-Ms 3000
$near = 'qwertyuiop asdfghjkl zxcvbnm'

for ($i = 0; $i -lt $text.Length; $i++) {
	$ch = [string]$text[$i]

	if (-not $NoTypos -and $ch -match '[a-zA-Z]' -and (Get-Random -Minimum 0 -Maximum 1000) -lt 25) {
		$k = $near.IndexOf($ch.ToLower())
		if ($k -ge 0) {
			$j = [Math]::Min($near.Length - 1, [Math]::Max(0, $k + $(if ((Get-Random -Maximum 2) -eq 0) { -1 } else { 1 })))
			$bad = $near[$j]
			if ($bad -ne ' ') {
				[void]$out.Append($bad); Save; Wait-Ms (Rand 370 720)
				$out.Length = $out.Length - 1; Save; Wait-Ms (Rand 90 160)
			}
		}
	}

	[void]$out.Append($ch); Save

	$delay = Rand 45 120
	if ($ch -eq ' ') { $delay += Rand 0 60 }
	if ($ch -match '[(){};,.]') { $delay += Rand 30 110 }
	if ($ch -eq "`n") {
		$delay = Rand 300 700
		if ($i + 1 -lt $text.Length -and $text[$i + 1] -eq "`n") { $delay += Rand 400 900 }
	}
	if ((Get-Random -Minimum 0 -Maximum 1000) -lt 20) { $delay += Rand 400 900 }
	Wait-Ms $delay
}
Wait-Ms 800
Write-Host "`nDone: $path"
