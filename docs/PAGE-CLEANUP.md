# 頁面輸出與空資料整理

## 套用方式

完整更新專案後，Windows setup 第一頁執行「安裝／啟動環境」，再以 Ctrl+F5 重新整理網站。Ubuntu 執行 `bash ubuntu/install.sh`。不需 Reset，保留現有資料與設定。

## 修正範圍

盤點 Home 與 Login 的 383 個 PHP 檔案，排除第三方套件及測試碼。修正舊頁面殘留的陣列傾印、SQL 驅動錯誤直接輸出、日期空值／字串處理、空圖表陣列、稼動率除以零、不完整 CSV 快取，以及年度資料不足五年時組成無效 SQL 欄名的問題。

- `common/Config/PageRuntime.php` 提供共用日期格式化與日期偏移；有效 DateTime 維持原行為，空日期顯示空白，字串日期可直接使用。不會將缺少日期變成今天。
- 201 處原本的 print_r／var_dump 呼叫已移除或改為安全的錯誤紀錄。SQL 查詢失敗的舊 die 分支改回 HTTP 500 與穩定 JSON 錯誤碼，不回傳資料列、SQL、帳密或驅動錯誤陣列。輸出前會清除尚未送出的頁面緩衝，避免 HTML 混入 JSON。
- 空資料的圖表回傳空集合；機台數為零時，稼動率為 null，避免除以零及虛構數值。實際缺少欄位仍依 PostgreSQL 相容機制使用 NULL，明細寫入 Console。
- 快取尚未產生時可先以空集合運作；舊快取的缺少欄位、過期機台資料及旗標會妥善處理。檔案實際無法讀寫仍屬錯誤，不冒充查詢成功。
- 移除頁面強制開啟 display_errors 的設定，交由伺服器設定管理；容器預設寫 PHP 錯誤紀錄，不把警告混入 JSON。測試環境仍開啟警告以檢查實際問題。
- 修正側欄繁體中文不需調整樣式時仍誤報未知語言的條件，移除整包語言資料的除錯傾印。

## 驗證

- PHP 語法檢查、共用日期／空值／資料傾印測試、SQL Server 原生委派測試。
- 394 組代表性查詢在隔離 PostgreSQL 核心執行通過。
- 75 個本機選單入口中，73 個在隔離資料庫下無 PHP 警告，另兩個依賴獨立 SPC 連線。
- 39 個不需表單參數的讀取／快取 AJAX 端點，以空資料及合成資料檢查；其中 38 個沒有 PHP 警告，另一個混用 IDCC 與獨立 SPC，需客戶的 SPC 連線。
- 空庫初始化與重跑保留資料測試。全部測試未連接客戶資料庫。

這次未窮舉所有表單參數、寫入操作及客戶實際資料。真實來源缺欄位不會因此憑空補出資料；網路、權限、資料庫不可用等真正錯誤仍需處理，不能保證永遠沒有 HTTP 500。

共用測試可執行 `php -n docker/tests/pg_compat/page_runtime.php`。若要查現場錯誤，可在專案根目錄執行：

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\windows\docker.ps1 compose logs --tail 100 web
```
