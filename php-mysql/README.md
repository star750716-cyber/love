# 家庭財務健康檢測｜智邦 PHP/MySQL 遷移開發版

> **備案，暫停使用（2026-12-16）**：已確認正式方案改為智邦主機＋Firebase。勿將本目錄部署至正式網站；請參考 [Firebase 管理後台及部署說明](../admin/README.md)。

此目錄是獨立開發版本，不會覆寫原網站，且不依賴 Firebase。正式網站的完整原始碼及核定題庫尚未取得／核對，故未進行前台切換，也未啟用資料收集。GitHub Pages 只能提供靜態網站，無法執行本目錄 PHP。

## 正式主機先決條件
- 銀行核准的智邦主機方案、HTTPS、受安全維護的 PHP 8.1 以上（優先選用仍受官方安全維護之版本）、PDO MySQL、InnoDB、utf8mb4、可在網站公開目錄之外保存設定檔、可定期備份及清理資料。
- 若反向代理終止 HTTPS，必須由主機商以可信方式正確設定 HTTPS 伺服器變數，不能盲目信任用戶傳入的 header。
- 銀行核准個資告知、資料管理單位、存放地點、保存期限、資料主體權利及配對分享機制；共用主機及管理員帳號需經資安審核。
- 正式環境建議管理後台另加 IP allowlist／VPN、MFA 或銀行 SSO，以及 WAF、備份加密、監控和滲透測試；目前僅有密碼登入、CSRF、session、限流、資料權限與查閱匯出稽核的應用程式基礎。

## 安裝（先測試環境）
1. 建立空 MySQL 資料庫與最小權限應用帳號（僅所需 SELECT/INSERT/UPDATE/DELETE，無 DDL）；由管理帳號匯入 database.sql。
2. 將 bootstrap.php、api.php、admin.php、frontend-adapter.js 放在同一 HTTPS 網站的 /wellness-backend/ 目錄。不要把資料庫 SQL、實際設定、題庫或管理文件公開部署。
3. 將 config.example.php 複製為網站根目錄之外的 wellness-config.php；填入 DSN、資料庫帳密、正確 HTTPS origin（不含尾斜線或路徑）、64 位十六進位隨機 app_key（用 PHP random_bytes(32)），設定檔案權限。保持 enabled=false。
4. 使用官方核定題庫製作 JSON（參考 question-bank.example.json），填入實際題庫版本、告知版本、人生階段代碼及題庫檔案絕對路徑。每個計分選項需設定 0–100 對應分數；核對分類題、不計分題、複選題和原計分邏輯。現有 compute 採各構面平均、再六構面平均；如正式版有不同算法，先修改後驗證。
5. 以可信本機 PHP CLI 產生管理員密碼雜湊（password_hash，PASSWORD_DEFAULT），再用 phpMyAdmin 或管理者 SQL 安全地新增 admins 資料列，username、password_hash、active=1。不要把明文密碼、正式設定或匯出的資料存入 GitHub。
6. 僅在測試主機設定 enabled=true，前往 /wellness-backend/admin.php 驗證登入。未授權者不得看到資料。
7. 確認正式前台原始碼，再新增同源 script src="/wellness-backend/frontend-adapter.js"，保留原來 CSS、畫面及 React 操作，以下鉤子依核定告知與真實使用者選擇接入：
   - 同意統計後：await WellnessAPI.view(true)
   - 開始檢測：await WellnessAPI.start({analyticsConsent,saveConsent})
   - 完成：await WellnessAPI.complete({answers,lifeStage:selectedLifeStage})；同意保存者送原始選項值，由伺服器核對題庫及計分。不同意保存者只傳完成事件，不傳作答或人生階段。未同意統計者保留原本本地結果，不啟動 API。
   - 重測：WellnessAPI.reset()；須等前一筆操作完成。
   - 網路失敗不得阻止使用者取得本地檢測結果，但應告知未成功儲存，避免虛增完成統計。
8. 配對遷移：原 Firebase 功能在正式站維持不變；在測試站以 pairCreate(true)、pairJoin(code,true)、pairStatus(code) 替代 Firebase create/get/update/onSnapshot。配對碼 8 碼、有效期限可設定、兩個不同 session 完成且同意資料保存及配對才可加入，僅共享六構面分數與合拍度。發起者頁面可在可見時每 10 秒查詢狀態，配對完成後停止。前台必須保留使用者的同意選擇；禁止未告知自動分享。當前設計不支援換裝置恢復舊的 MySQL 檢測 session。
9. 測試新舊配對、單人/雙人、資料儲存、題庫計分與行動建議的等值性；舊 Firebase 配對碼不會自動轉換成 MySQL 配對碼。安排既有配對使用期限，或經銀行授權規劃匯出及遷移；不得直接把歷史資料複製到 GitHub。
10. 通過主機、銀行資安及使用者驗收後，正式部署。備份資料庫及程式，建立可回退流程。正式資料只儲存於核准 MySQL 環境。

## 管理後台
- 管理員：/wellness-backend/admin.php
- 瀏覽次數（PV）、開始人次、完成檢測人次、依開始日期群組計算的完成率。均以成功寫入的事件為準，不等於不重複自然人。只有允許統計者會被記錄。
- 合作來源篩選；source=chb-line / branch / health-center / hospital / event / social（可另行設定更細代碼）。
- 查詢同意儲存的逐題資料，按日期、來源、人生階段、紀錄編號篩選。
- 單筆、批次 PDF：進入報表頁以瀏覽器列印並選擇儲存 PDF；批次匯出最多 1000 筆，支援繁中可搜尋文字。不包含直接伺服器生成 PDF 檔的套件。
- CSV：UTF-8 BOM、逐題長表格式；避免試算表公式注入。
- 資料存放時間以 UTC，後台以臺灣時區顯示。

## 驗收及維運尚待實際執行
- PHP lint、MySQL schema 匯入及所有 API 的端對端測試；並發提交、重試、配對撞碼、過期、錯誤及非管理員權限測試。
- 測試正式題庫完整性、分數逐題對照、複選、不計分題與人生階段。
- 測試瀏覽統計、拒絕保存時不傳答案、逐筆／批次 PDF、CSV 內容一致。
- 安全測試：CSRF、XSS、SQL injection、session、帳號暴力嘗試、越權讀取及匯出；目前未經正式資安驗證。
- 依核准保存期設定主機定期清理（包括 visits、assessments、配對、限流及 audit logs，稽核資料可另設保留期），刪除前先確認政策與備份管理。config 的 retention_days 尚非自動清理排程。
- 舊網站未曾儲存的逐題答案無法回溯。GitHub Pages 無法執行 PHP；須在智邦或等效 PHP/MySQL 測試環境驗收。
