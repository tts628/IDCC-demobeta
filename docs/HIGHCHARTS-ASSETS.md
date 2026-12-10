# Highcharts 頁面套件整理

## 修正原因與範圍

應用頁面原本混用本機 Highcharts 8.1.2 與未固定版本的 CDN 模組。部分頁面把 exporting.js 註解掉，卻仍載入 export-data.js；另有過期相對路徑及另存網頁產生的 .下載 資源引用。這些情況會造成模組在缺少相依物件時讀取 prototype，或重複載入主程式。

42 個應用頁面的 Highcharts 引用統一使用 `/common/IDCC_plugin/highcharts-idcc.js?v=8.1.2-idcc1`。沿用專案現有的 8.1.2 套件，主程式與全部模組版本一致；不因 CDN 自動更新而混入其他版本。第三方原始套件及隱藏歷史快照沒有改寫。

## 載入與維護

`docker/build-highcharts.py` 依序組合現有主程式、highcharts-more、3D、sankey、organization、cylinder、solid-gauge、variable-pie、data、exporting、export-data、no-data-to-display、accessibility。原始版權與授權註記完整保留。

同一個視窗重複載入此套件時，沿用既有 Highcharts 及圖表，不重新執行主程式。若另有不同版本的 Highcharts 先載入，會明確報版本衝突，不會默默混用。主題仍依頁面原有需求另行載入。本來沒有匯出選單的頁面，以 data-idcc-exporting=false 保留原本行為；單一圖表自己的 exporting 設定仍可覆寫預設值。

套件已提交到版本庫，Docker 建置時也會重新產生並檢查來源版本。修改原始套件時，應同時更新版本、重建套件、更新頁面快取版本並重跑測試，避免只換其中一個模組。

## 套用

完整更新專案後，在 Windows setup 第一頁執行「安裝／啟動環境」，或 Ubuntu 執行 `bash ubuntu/install.sh`。完成後以 Ctrl+F5 重新整理。此修改不需要 Reset，也不變更資料庫。

圖表套件不再需要即時從 Highcharts CDN 下載。圖片／PDF 匯出所需的服務仍沿用原本 Highcharts 設定，這次沒有變更匯出伺服器或其他第三方套件。

## 驗證

- `python docker/tests/highcharts/check-assets.py`：盤點目前 42 個應用頁面，確認只載入一次共用套件、沒有個別版本混用，且保留匯出選單設定。
- `docker/tests/highcharts/smoke.html`：以瀏覽器從檔案開啟，測試基本圖表、solid gauge、sankey、CSV、HTML 表格、SVG 匯出，以及重複載入與選單設定。測試結果顯示於頁面下方，errors 應為空陣列。
- 實際以 Chrome 無介面模式測試，上述項目通過，沒有 prototype 或主程式重複載入錯誤。42 個頁面的 PHP 語法與資源引用檢查通過。

測試沒有連接客戶資料庫，也沒有窮舉每個頁面的實際資料、互動與圖表視覺配置。

參考：[官方安裝說明](https://www.highcharts.com/docs/getting-started/installation)、[官方匯出模組說明](https://www.highcharts.com/docs/export-module/export-module-overview)。
