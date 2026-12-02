> 目前三組設定為：IDCC Server＝自動填入的正式 PostgreSQL；DemoIDCC Server＝SQL Server 測試連線；SPC Server＝獨立 SQL Server。Demo 開啟只改變網站 IDCC 的來源，不影響 SPC。詳見 [資料庫設定](DATABASE-SETUP.md)。

# Windows 安裝與設定介面

開啟 `windows/setup.cmd`。需要 Windows PowerShell 5.1 與內建 Windows Forms，使用同一 Windows 帳號授予管理員權限。GUI 只呼叫原本安裝／重設流程，不會自動卸載既有 Docker Desktop。

## 可以先不設定資料庫

「安裝環境」頁選擇連接埠後按「安裝／啟動」。資料庫連線可以全部留空。環境仍會建立 Apache/PHP 與空的 PostgreSQL。缺少 SQL Server 設定的頁面回應「尚未設定資料庫」，不代表安裝失敗。下方以進度條與白話文字顯示目前步驟，首次啟用 WSL 可能需要重開機；重開後再開啟此工具繼續。

## 獨立設定資料庫

之後可只開 `windows/database-setup.cmd`。DemoIDCC、SPC 分開填寫。每組四欄須完整，或全部留空。密碼遮蔽顯示，存本機 `.env`，不記錄在執行參數或日誌。原有其他環境變數與註解保留。工具儲存時會處理密碼中的引號、反斜線與 $。原有使用變數插值的複雜 `.env` 設定請用文字編輯器維護。

「只儲存」不改正在執行的容器；「儲存並套用」重建容器使環境變數生效；請先完成環境安裝。「測試已儲存的連線」測試容器目前設定，逐一測試 PostgreSQL 與已填寫的 IDCC/SPC SQL Server 是否能連線（SQL Server 會測 SQLSRV 與 PDO），留空的 SQL Server 會略過。不要把診斷中的略過當成已連線成功。

Demo 預設勾選，使用既有 SQL Server。取消勾選後使用正式 PostgreSQL；先重跑安裝建立缺少的空業務表與 View，舊頁面由共用相容層查詢。尚無資料的模組會顯示空資料。

## 選擇左側頁面

開啟 `windows/pages-setup.cmd` 或主介面的「頁面選擇」。目前列出 77 個選單項目，依原分類顯示，提供全部保留／全部取消。儲存於本機 `.idcc-pages.json`，不刪程式檔、不提交 Git；沒有設定檔時全部保留。共用底層目錄的項目會連動，以免隱藏選單後仍透過共用 API 進入。

第一次更新到此版本必須重建映像，啟用 PHP 的 request guard。之後修改勾選，按 Ctrl+F5 即可更新選單。停用的本機頁面目錄內 PHP 入口／API 會回應 403；設定檔格式錯誤會回應 503，請用設定工具修正。首頁、共用框架、非選單模組保持可用。外部網站只能隱藏本機入口，無法限制外站存取。這是部署功能開關，不是使用者帳號權限系統，也不防止本機管理者修改程式／設定。

## 重設與更新

主介面的重設按鈕先顯示確認對話框，保留資料、密碼、`.env` 與頁面設定。原本 `windows/reset.cmd` 仍要求輸入 RESET。作業中無法關閉主視窗，避免誤以為安裝已結束。

更新時除了保留 `.env`、`.env.postgres`、`.idcc-docker-backend` 與 `env.json`，也要保留 `.idcc-pages.json`。手動鏡像同步的 `/XF` 清單請加入 `.idcc-pages.json`。PostgreSQL 資料仍在 Docker volume，資料夾備份不包含該資料卷。

## 開啟時閃退

新版入口改用獨立 launch-setup.ps1，固定使用 Windows PowerShell 5.1 的 STA 模式，失敗時保留視窗。開啟介面需要完整專案，不能只下載 windows 資料夾。可能原因包含檔案未同步完整、啟動參數／路徑、UAC 取消，或介面載入錯誤；需以實際錯誤判斷。

啟動失敗紀錄保存在 `%LOCALAPPDATA%\IDCC-DemoBeta\setup-startup.log`。只記錄啟動錯誤，不列出資料庫設定或環境變數。若舊版仍然閃退，可在 PowerShell 手動執行並保留錯誤：

```powershell
powershell.exe -NoProfile -STA -NoExit -ExecutionPolicy Bypass -File 'C:\IDCC-demobeta-main\windows\setup.ps1'
```

請提供錯誤訊息，以確認原因。

## 進度與結果

執行安裝、套用資料庫設定、連線測試、重設時，介面只顯示進度條、目前步驟與白話結果，不顯示指令、JSON 或結束代碼。進度條會依觀察到的實際流程階段由 0% 累積到 100%，不再使用來回移動的等待動畫。這是流程步驟進度，不是下載位元組或剩餘時間的百分比；某階段較久時會停留，並顯示目前工作。安裝會經過系統準備、引擎啟動、映像建置、服務啟動與完成等階段。失敗或需要重開機時保留當時進度，不會假裝完成；新作業從 0% 開始。

「資料庫設定已套用」代表容器已載入設定，仍須另按測試確認連線。「連線測試」會分別列出 IDCC（PostgreSQL）、DemoIDCC、SPC，區分登入失敗、憑證、網路或驅動問題，留空略過的連線不會顯示為測試成功。需要重新啟動 Windows 時也會另行提示。原始輸出只保留在本次執行的暫存診斷檔，介面不直接顯示。

## 只測試連線

介面的連線測試不再檢查業務資料表、欄位、日期範圍或首頁 API。它只建立連線，執行不涉及資料表的 SELECT 1，並在結束時關閉連線；不修改資料。SQL Server 會確認 SQLSRV 與 PDO 兩種網站使用的連線方式，單一方式失敗也會說明是哪個方式。

三個資料庫分開測試、分開顯示結果，其中一個失敗仍會繼續測其他項目。未填完整顯示「尚未設定，已略過」，不算連線成功。測試使用容器已載入的設定，修改後先儲存並套用。舊的 diagnose-db.php 為額外深入檢查工具，已不由此按鈕呼叫。


## 查看 View 建立狀態

Windows setup 的「資料同步」頁提供「檢查 View 狀態與缺少欄位」按鈕。檢查完成後會開啟可捲動的明細視窗，逐一列出八個 View：是否已建立、能否讀取、目前欄位、缺少的預期輸出欄位，以及暫以 NULL 代替的來源欄位。名稱被其他物件占用也會另外標示。

這是唯讀檢查，固定查正式 IDCC PostgreSQL，不受 Demo 模式影響，不會啟用同步或修改資料。來源欄位依「已同步至 spc 的結構」判斷，不會即時連線 SPC；來源新增欄位後，需完成下一次同步再檢查。檢查不逐筆掃描資料，也不代表資料值皆完整。

命令列亦可在專案根目錄執行：

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\windows\docker.ps1 compose exec -T web php DataExchange/view-status.php
```

按鈕需要新版容器內程式；完整更新專案後，先在第一頁執行「安裝／啟動環境」。
