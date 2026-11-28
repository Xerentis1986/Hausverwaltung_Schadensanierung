$root = Split-Path -Parent $PSScriptRoot
$outDir = Join-Path $root "dist\modules"
New-Item -ItemType Directory -Force -Path $outDir | Out-Null

$modules = @{
    pos = "Registrierkasse"
    mail = "E-Mail Belegversand"
    inventur = "Inventur"
    preispflege = "Preispflege"
    stuecklisten = "Stuecklisten"
    mehrlager = "Mehrlager"
    kundenpreise = "Kundenpreise"
    datev = "DATEV-Export"
    chargen = "Chargen"
    servicevertraege = "Servicevertraege"
    aussendienst_pro = "Aussendienst Pro"
    disposition = "Disposition"
    assistant = "Helix"
    website = "Website CMS"
    field_app = "Field App"
    maintenance = "Wartung"
    delivery_notes = "Lieferscheine"
    issue_slips = "Ausfolgescheine"
    warehouse_worker = "Lagerarbeiter"
    reminders = "Mahnungen"
    labels = "Artikeletiketten"
    purchase_orders = "Bestellungen"
    crm_suite = "CRM-Suite"
    pool_shop = "Online-Shop"
}

foreach ($slug in $modules.Keys) {
    $src = Join-Path $root "modules\$slug"
    if (-not (Test-Path $src)) { continue }
    $manifest = Join-Path $src "module.json"
    if (-not (Test-Path $manifest)) {
        $json = @{
            slug = $slug
            name = $modules[$slug]
            version = "1.0.0"
            description = "$($modules[$slug]) fuer MasterDesk Pro"
            permission_key = $slug
            bundled = $true
        } | ConvertTo-Json
        Set-Content -Path $manifest -Value $json -Encoding UTF8
    }
    $zipPath = Join-Path $outDir "$slug.zip"
    if (Test-Path $zipPath) { Remove-Item $zipPath -Force }
    Compress-Archive -Path $src -DestinationPath $zipPath -Force
    Write-Host "OK $slug.zip"
}
Write-Host "Fertig: $outDir"
