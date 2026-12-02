function Get-ViewStatusTask {
    param([string]$Text='',[int]$ExitCode=-99999)
    $view=[pscustomobject]@{Title='正在檢查 View 建立狀態與來源欄位';Detail='只讀取正式 PostgreSQL 的結構，不修改資料，也不連線 SPC。';State='Running';Complete=($ExitCode -ne -99999);Progress=0}
    if(!$view.Complete){return $view}
    $report=$null
    foreach($line in ($Text -split "`r?`n")){
        try{$item=$line|ConvertFrom-Json -ErrorAction Stop;if($item.stage -eq 'view_status'){$report=$item}}catch{}
    }
    if(!$report -or !$report.ok -or $ExitCode -ne 0){
        $view.Title='View 狀態尚未取得';$view.State='Error'
        $view.Detail='請確認正式 PostgreSQL 與網站容器已啟動、設定已套用且帳號具有讀取權限；若正在同步，請稍後再按一次檢查。'
        return $view
    }
    $labels=@{ready='已建立，來源欄位齊全';partial='已建立，但有缺少欄位或來源表';missing='尚未建立';wrong_type='名稱被其他物件占用，並非 View';unreadable='已建立，但無法讀取（請檢查權限或相依物件）'}
    $lines=New-Object 'Collections.Generic.List[string]'
    $lines.Add('檢查目標：正式 IDCC PostgreSQL；依已同步至 spc 的來源結構判斷，不代表 SPC 即時結構。')
    $lines.Add('檢查時間（UTC）：'+$report.checked_at)
    $lines.Add('缺少來源欄位時，需等來源提供該欄位並完成下一次同步，View 才會帶入資料。')
    $problem=0
    foreach($row in @($report.views)){
        if($row.status -ne 'ready'){$problem++}
        $label=$labels[[string]$row.status];if(!$label){$label='狀態無法判斷';$problem++}
        $lines.Add('');$lines.Add($row.name+'：'+$label+'（'+$row.column_count+' 個欄位）')
        $lines.Add('目前 View 欄位：'+$(if(@($row.columns).Count){$row.columns -join ', '}else{'無'}))
        $lines.Add('缺少來源表：'+$(if(@($row.missing_source_tables).Count){$row.missing_source_tables -join ', '}else{'無'}))
        $lines.Add('缺少來源欄位（暫以 NULL 代替）：'+$(if(@($row.missing_source_columns).Count){$row.missing_source_columns -join ', '}else{'無'}))
        $lines.Add('View 缺少預期輸出欄位：'+$(if(@($row.missing_view_columns).Count){$row.missing_view_columns -join ', '}else{'無'}))
    }
    if(@($report.views).Count -ne 8){$problem++;$lines.Add('檢查結果不完整，預期應有八個 View。')}
    $view.Title=if($problem){'View 檢查完成：有 '+$problem+' 個項目需確認'}else{'八個 View 已建立，來源欄位齊全'}
    $view.State=if($problem){'Warning'}else{'Success'};$view.Progress=100;$view.Detail=$lines -join "`r`n"
    return $view
}
Export-ModuleMember -Function Get-ViewStatusTask
