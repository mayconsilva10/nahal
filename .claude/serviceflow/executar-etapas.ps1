<#
.SYNOPSIS
    Executa as etapas do ServiceFlow, cada uma em uma sessao nova do Claude Code (contexto limpo).

.DESCRIPTION
    Le .claude/serviceflow/PROGRESSO.md, encontra a proxima etapa (em andamento > pendente),
    roda `claude -p --agent serviceflow-etapa` para ela e repete ate concluir tudo,
    encontrar uma etapa bloqueada ou estourar as tentativas.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .claude/serviceflow/executar-etapas.ps1
    powershell -ExecutionPolicy Bypass -File .claude/serviceflow/executar-etapas.ps1 -SemRestricoes
    powershell -ExecutionPolicy Bypass -File .claude/serviceflow/executar-etapas.ps1 -AteEtapa 5
#>
param(
    [int]$TentativasPorEtapa = 3,
    [int]$AteEtapa = 99,
    [switch]$SemRestricoes
)

$ErrorActionPreference = 'Stop'
$raiz = Resolve-Path (Join-Path $PSScriptRoot '..\..')
Set-Location $raiz
$progresso = Join-Path $PSScriptRoot 'PROGRESSO.md'
$logs = Join-Path $PSScriptRoot 'logs'
New-Item -ItemType Directory -Force $logs | Out-Null

function Get-StatusEtapas {
    $linhas = Get-Content $progresso -Encoding utf8
    foreach ($linha in $linhas) {
        if ($linha -match '^\|\s*(\d+)\s*\|\s*([^|]+?)\s*\|\s*([^|]+?)\s*\|') {
            [pscustomobject]@{ Numero = [int]$Matches[1]; Nome = $Matches[2]; Status = $Matches[3].Trim() }
        }
    }
}

function Get-ProximaEtapa {
    $etapas = @(Get-StatusEtapas)
    $bloqueada = $etapas | Where-Object { $_.Status -eq 'bloqueada' } | Select-Object -First 1
    if ($bloqueada) { return @{ Bloqueada = $bloqueada } }
    $atual = $etapas | Where-Object { $_.Status -eq 'em andamento' } | Select-Object -First 1
    if (-not $atual) { $atual = $etapas | Where-Object { $_.Status -eq 'pendente' } | Select-Object -First 1 }
    return @{ Etapa = $atual }
}

$modo = if ($SemRestricoes) { @('--dangerously-skip-permissions') } else { @('--permission-mode', 'acceptEdits') }
$tentativas = @{}

while ($true) {
    $proxima = Get-ProximaEtapa
    if ($proxima.Bloqueada) {
        Write-Host "Etapa $($proxima.Bloqueada.Numero) bloqueada. Veja a secao 'Bloqueios' em PROGRESSO.md." -ForegroundColor Red
        exit 2
    }
    $etapa = $proxima.Etapa
    if (-not $etapa) { Write-Host 'Todas as etapas concluidas.' -ForegroundColor Green; exit 0 }
    if ($etapa.Numero -gt $AteEtapa) { Write-Host "Parando antes da etapa $($etapa.Numero) (limite -AteEtapa)."; exit 0 }

    $tentativas[$etapa.Numero] = 1 + [int]$tentativas[$etapa.Numero]
    if ($tentativas[$etapa.Numero] -gt $TentativasPorEtapa) {
        Write-Host "Etapa $($etapa.Numero) nao concluiu apos $TentativasPorEtapa sessoes. Verifique PROGRESSO.md e os logs." -ForegroundColor Red
        exit 3
    }

    $retomada = if ($etapa.Status -eq 'em andamento') { " Retome a partir da secao 'Em andamento' do PROGRESSO.md." } else { '' }
    $prompt = "Execute a Etapa $($etapa.Numero) ($($etapa.Nome)) do plano do ServiceFlow seguindo suas instrucoes.$retomada"
    $arquivoLog = Join-Path $logs ("etapa-{0:D2}-tentativa-{1}.log" -f $etapa.Numero, $tentativas[$etapa.Numero])

    Write-Host "==> Etapa $($etapa.Numero) - $($etapa.Nome) (sessao $($tentativas[$etapa.Numero]))" -ForegroundColor Cyan
    & claude -p $prompt --agent serviceflow-etapa @modo | Tee-Object -FilePath $arquivoLog

    $depois = Get-StatusEtapas | Where-Object { $_.Numero -eq $etapa.Numero }
    Write-Host "    Status apos a sessao: $($depois.Status)"
}
