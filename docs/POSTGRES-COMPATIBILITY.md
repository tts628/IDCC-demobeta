# 全頁面 PostgreSQL 相容處理

Demo 關閉時，IDCC 的舊 procedural 與 PDO 查詢皆使用正式 PostgreSQL。Demo 開啟時仍使用 DemoIDCC SQL Server；SPC 一律保留自己的 SQL Server 連線。

## 套用

1. 停用定時同步並關閉 setup，更新完整專案。
2. 開啟 Windows setup 第一頁，按「安裝／啟動環境」；Ubuntu 執行 `bash ubuntu/install.sh`。這次必須重建映像，安裝固定版本的 SQLGlot／Python 執行環境。
3. 安裝會確認 `BatchDyeingCentral`、建立缺少的業務表與 View；已有資料與欄位型別保留，不 reset、不刪資料卷。完成後可在第二頁關閉 Demo，儲存並套用，再到第四頁按需要啟用同步。

驗證指令（Windows 專案根目錄）：

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\windows\docker.ps1 compose exec -T web php docker/diagnose-pages.php
```

成功會顯示 `ok: true`、65 張應用表、8 個業務 View；不會輸出密碼。

## 資料範圍

- `spc` 的七張原始表與 `public` 的八個業務 View，仍由 DataExchange 同步。首次安裝尚無來源資料時，可先建立沒有虛構欄位的空原始表，View 依既有契約提供 NULL；第一次同步會加入來源的實際欄位。
- `docker/application-schema.json` 定義其餘 65 張業務／維護／匯入／登入空表。依現有程式查詢與表單欄位提供可用的相容結構，不放示範業務資料，不從 SPC 擅自同步其他模組。
- 缺少的業務表會建立，已有實體表只增加缺欄位，不強制改型別、不刪欄。已存在的 View 會保留，避免將它改成空表。初始化在交易內執行，與同步共用互斥鎖。
- 登入資料也是空的；不會自動建立管理員或搬移 Demo 帳號。需要另外建立／匯入帳號並依原流程審核。資料匯入頁亦需先配置原本的檔案／工作表／欄位對應。
- 尚未提供的動態 FinishMachines_／Maintenance_ 讀取來源，以該模組的型別契約回傳零筆空集合並提示資料未提供；不會改讀另一台機台的資料，也不允許對不存在的表寫入。
- 額外的 `spt_values` 是 SQL Server 數字序列的相容工具 View，不是示範業務資料。

## 執行方式

`PgConnection` 統一轉換 T-SQL，`SqlBridge` 保留舊 sqlsrv 函式介面的取資料方式；237 個舊程式檔改走此入口。直接使用 PDO 的 IDCC 頁面也使用同一個連線類別。日期欄位仍配合 ReturnDatesAsStrings 選項回傳字串或 DateTime；分頁、筆數、參數引用、binary 資料均有對應處理。

轉換採固定版本 SQLGlot 30.32.0 的語法樹，包含 TOP、分頁、識別字引號、日期函式、ISNULL／COALESCE、CONVERT／TRY_CONVERT、部分系統查詢及跨資料庫名稱。舊 IDCC 查詢內的 dbo／舊資料庫前綴會對應到正式庫內的 public／spc，不會因此連回 Demo。

DATEDIFF 另外維持 SQL Server 的時間邊界計算及週日起算規則；PostgreSQL session 時區跟隨容器 TZ，預設 Asia/Taipei。空 IN 選項會得到空集合結果；除以零與無法解析的轉型結果為 NULL。

缺少的 View 欄位暫以 NULL 查詢，初次載入與 AJAX 的缺欄位／空資料提示統一寫到 F12 Console（warn／info），不在頁面頂端建立提示區塊；缺欄位警告會列出資料表／欄位名稱（例如 DyeMachines.SomeColumn），初次載入與 AJAX 都適用；相同缺失清單會去除重複訊息。AJAX 欄位清單過長時會標示顯示數與總數。真正的連線／SQL 轉換問題仍會回報，不會冒充查詢成功。前端不再因未初始化的選項、空的前十名陣列或重複 session 產生 PHP 錯誤。DyeMachineSummary 另修正空資料提示、JSON 錯誤回應、色碼及缺少警報資料時的顯示。

## 驗證範圍

- 394 組由現有頁面抽取並填入代表性參數的查詢，在隔離 PostgreSQL 核心上執行；每組於交易後回復，不接客戶資料庫。
- 日期邊界、Unicode／引號參數、流水號、metadata 欄名、舊 DateTime 行為、引用參數與 binary 資料另有驗證。
- 新空庫初始化及重跑保留資料測試。
- 75 個本機選單入口中，73 個在空 PostgreSQL 下沒有 PHP 警告；另外兩個（RealTimeDelay、RealTimeAlarm）使用獨立 SPC，需要客戶的 SPC 連線。另兩個外部連結未作本機 HTTP 測試。
- 真正 SQL Server 的遠端整合、客戶實際資料內容及所有篩選組合仍需在客戶環境確認。SQL Server／SPC 的原生函式委派有獨立測試。

開發測試放在 `docker/tests/pg_compat`，不透過網站執行。`native_passthrough.php` 可用 `php -n` 執行；`run_postgres.php` 只接受命名為 `idcc_compat_test...` 的拋棄式測試庫，使用 IDCC_TEST_PG_DSN／USER／PASSWORD；加 `--initialize` 可建立測試結構。不要用正式庫作測試。

技術參考：[SQLGlot 文件](https://sqlglot.com/sqlglot.html)、[PostgreSQL 有效性檢查](https://www.postgresql.org/docs/17/functions-info.html#FUNCTIONS-INFO-VALIDITY)。


後續頁面輸出、日期與空資料處理請參閱 [頁面整理紀錄](PAGE-CLEANUP.md)。
