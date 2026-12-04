# Opens the manual in Microsoft Word, refreshes the table of contents and page fields, saves it,
# and optionally exports a PDF copy. Needs Word on Windows.
# Usage: powershell -ExecutionPolicy Bypass -File word.ps1 [-Pdf C:\path\to\User-Manual.pdf]
param([string]$Docx = (Join-Path $PSScriptRoot '..\User-Manual.docx'), [string]$Pdf = '')
$Docx = (Resolve-Path $Docx).Path
$word = New-Object -ComObject Word.Application
$word.Visible = $false
$word.DisplayAlerts = 0
try {
  $doc = $word.Documents.Open($Docx)
  foreach ($toc in $doc.TablesOfContents) { $toc.Update() }
  $doc.Fields.Update() | Out-Null
  $doc.Save()
  if ($Pdf) { $doc.ExportAsFixedFormat($Pdf, 17) }
  "pages: " + $doc.ComputeStatistics(2)
  $doc.Close()
} finally { $word.Quit() }
