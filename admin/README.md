# 2026-12-16 最新前台部署（使用者上傳的 ChatGPT Sites 原始碼）

- 前台：`wellness/index.html`，原始檔 `index(2).html`（32 道問卷題、人生階段及結果頁獨立複選回饋），保留既有視覺、計分及 Firebase 配對。
- 正式網站預覽：https://star750716-cyber.github.io/love/wellness/
- 虛構資料驗收：https://star750716-cyber.github.io/love/wellness/?test=1
- 後台：https://star750716-cyber.github.io/love/admin/
- Firebase 新專案：financial-health-fbcef。舊配對專案不變；測試模式不寫入舊配對資料庫。
- 必須在新專案發布最新版 admin/firestore.rules（新增 test 欄位、回饋更新與正式收集核准條件）；不可以覆蓋舊配對專案規則。
- 測試：以虛構資料在 ?test=1 頁面勾選兩種同意、完成檢測、在結果頁選擇並點「儲存回饋」，然後在後台選「測試資料」及重新整理，檢查瀏覽、開始、完成、32 題答案、六構面、人生階段、回饋、PDF/CSV 匯出。不得用真實財務資料做測試。
- 通過權限、問卷、匯出及告知驗收前，不開啟正式收集。正式啟用須同時在新專案 Firestore 由專案管理員建立 wellness_settings/collection 文件，設 productionApproved（boolean）為 true，並將 admin/firebase-config.json 的 productionApproved 設為 true。先把告知草案換成核定版本，確認資料保存期限與權利行使資訊，特別是未成年受測者的處理。
- 智邦部署時保持 wellness/ 與 admin/ 相對路徑不變；Firebase Authentication 授權正式網域及核准測試網域。GitHub 不儲存真實填答資料。
- PDF 目前經瀏覽器列印儲存，非直接生成二進位 PDF。尚未實際驗證 Firebase 控制台權限或執行端對端測試。

---

# 家庭財務健康檢測｜管理後台

> 2026-12-16 確認正式部署架構：智邦主機 + Firebase。PHP/MySQL 開發版暫停使用，保留作為備案。既有 Firebase 伴侶配對功能不變。

本目錄獨立部署，不修改既有檢測畫面。已填入 financial-health-fbcef 設定並開啟程式設定開關；正式前台未接入，Firebase 實際安全規則及權限仍須驗證。不要將實際填答紀錄、管理員密碼或服務帳戶金鑰上傳 GitHub。

## 智邦正式主機部署

- 智邦以 HTTPS 提供原有前台 HTML、CSS、JavaScript、圖片及 `admin/` 管理介面；GitHub 只作原始碼版本管理，不存放真實填答資料。
- 既有 `family-financial-wellness` Firebase 專案維持伴侶配對；數據管理建議另設專案隔離權限。若使用同一專案，須先取得並審查既有 Firestore 規則，再合併新增集合規則，絕不可直接套用此目錄的完整規則而覆蓋配對權限。
- 將核定版前台及 `admin/index.html`、`admin/telemetry.js`、`admin/firebase-config.json` 上傳到智邦同一正式網站；前台由 `./admin/telemetry.js` 匯入（依實際檔案目錄調整）。管理後台網址為正式網域加 `/admin/`。
- Firebase Authentication 加入智邦正式網域及核准測試網域；設定 API key 網域限制與 App Check 時須核對原配對服務相容性。
- 正式前須由銀行確認外部雲端資料存放區域、跨境傳輸、存取權限、保存期限及資安要求，並完成實際驗收。設定開關依業主要求開啟，但正式前台須待安全規則及權限測試通過後才能接入。

## 上線步驟

1. 建立專用 Firebase 專案（與現有伴侶配對資料庫隔離）。啟用 Firestore（正式模式）與 Authentication：Anonymous 及 Email/Password。設定 GitHub Pages、正式前台的 authorized domains（依實際部署）。
2. 在 Firestore 發布本目錄 firestore.rules。此為獨立專案規則，切勿直接覆蓋原配對專案規則。使用 emulator 測試非管理者不可讀、未同意不可寫、管理者可讀、管理者文件不可由客戶端修改。正式上線前建議啟用 App Check、限流、預算告警與完整伺服器端答案驗證；現有規則可限制欄位，但無法保證客戶端提供的分數或答案未被偽造。
3. 在 Authentication 建立管理者帳號（請用安全管道設定密碼），取得 UID；在 Firestore 由專案管理者建立 wellness_admins/{UID}，欄位 active=true（布林值）。不在網站公開帳密。
4. 建立 Web App 並將 Firebase 公開用戶端設定填入 firebase-config.json 的 firebase 欄位。完成安全規則與存取驗證後才把 enabled 改成 true。此設定不是私密管理金鑰。
5. 在原始檢測網站加入 telemetry.js，僅加資料收集鉤子，不改原本題庫、計分或樣式。須先確認正式網站原始碼；不得用較舊 GitHub 版本取代正式站。
6. 按照下述接入範例整合開始、完成、重測。先明確告知收集目的、資料欄位、管理單位、使用期間、保存與刪除方式、權利行使及是否自願；由銀行／研究團隊審核，依同意狀態決定是否保存答案。瀏覽與開始統計亦需依適用的隱私告知及同意機制啟用。
7. 測試用戶可在拒絕儲存時取得本地結果；選擇同意時，每次完成只產生一筆紀錄，確認複選標籤完整、統計時間為 Asia/Taipei；管理者登入可看明細，未授權者即使知道網址也不能讀取。測試 PDF 繁體中文字、單筆及篩選匯出。PDF 以瀏覽器列印對話框的「儲存為 PDF」完成，檔案不會傳至第三方。
8. 保留紀錄須遵守核准的保存期限與刪除程序（由有權限的 Firebase 管理員處理），正式環境設定監控、備份及權限稽核。

## 接入前台示意（不是已修改的正式網站）

```html
<script type="module">
import * as telemetry from './admin/telemetry.js';
// 使用者已閱讀且符合核准的瀏覽統計告知／同意時才呼叫：
// await telemetry.recordView({analyticsConsent: true});
</script>
```

- 按下開始檢測：在原本 setStep('assessment') 前後呼叫 window.WellnessTelemetry?.beginAssessment({analyticsConsent: 已取得明確統計同意的布林值, allowStorage: 已取得明確保存作答同意的布林值})。開始／完成統計也須符合核准告知；若使用者未同意統計，勿啟動 telemetry。
- 完成檢測（原 submitAndCalculate 中得出 scores、finalTotal、selectedLifeStage 時）：呼叫 await window.WellnessTelemetry?.finishAssessment({questions: QUESTIONS, answers, scores, total: finalTotal, lifeStage: selectedLifeStage, version: '正式核定題庫版本編號'})。應處理錯誤、提示未成功儲存但不影響本地結果。
- 重新檢測：window.WellnessTelemetry?.resetAssessment()。
- 題庫需為 {id, dim, text, options:[{val,label}]}，answers 為 id 對應值或複選陣列；保留施測時題目原文及選項文字，避免題庫改版使歷史資料失真。

## 指標定義
- 瀏覽次數：已成功寫入的 page view 事件，不是獨立訪客。
- 開始檢測：開始事件的不同 assessmentId 數。
- 完成檢測人次：成功寫入的不同 assessmentId 完成事件，不等於不重複自然人。未同意保存答案者仍可在允許統計時計入完成事件，不留逐題資料。
- 完成率：日期區間內開始的檢測，其對應完成事件數／開始紀錄數。日期範圍依臺灣時區。
- 歷史瀏覽與未曾儲存的逐題答案不能回溯補登。
- PDF：單筆及篩選結果列印，於系統列印對話框選擇儲存 PDF。CSV 供後續問卷統計。
