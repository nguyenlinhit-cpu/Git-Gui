# Sơ đồ bổ sung cho Chương 3 (Activity, Sequence & Kiến trúc tổng thể)

Mở [app.diagrams.net](https://app.diagrams.net) (hoặc draw.io Desktop), chọn **Arrange → Insert → Advanced → Mermaid…**, dán từng khối mã bên dưới vào để tạo sơ đồ và xuất PNG chèn vào **Chương 3** của báo cáo.

---

## Hình 3.6: Biểu đồ hoạt động — Luồng khôi phục tệp/thư mục an toàn (Restore)

```mermaid
flowchart TD
    Start((Bắt đầu)) --> OpenTab[Mở tab Khôi phục và chọn commit đích]
    OpenTab --> PickMode[Chọn chế độ 1 tệp hoặc Nhiều tệp / thư mục]
    PickMode --> ShowConfirm[Hiển thị hộp thoại xác nhận liệt kê các tệp sẽ khôi phục]
    ShowConfirm --> UserConfirm{Người dùng xác nhận?}
    UserConfirm -- Hủy --> CancelEnd((Kết thúc - Giữ nguyên dữ liệu))
    UserConfirm -- Xác nhận --> CallApi[Gửi yêu cầu POST /api/restore tới Backend PHP]
    CallApi --> CheckDirty{Tệp chọn có thay đổi chưa commit hoặc thiếu ở commit đích?}
    CheckDirty -- Có --> Reject[Từ chối yêu cầu và trả thông báo lỗi chi tiết]
    Reject --> CancelEnd
    CheckDirty -- Không --> RunGit[Backend thực thi lệnh Git khôi phục tệp từ commit đích]
    RunGit --> RefreshUI[Frontend tự làm mới cây Explorer và khung Code & Blame]
    RefreshUI --> Done((Kết thúc thành công))
```

---

## Hình 3.7: Biểu đồ hoạt động — Luồng đẩy mã nguồn chọn lọc lên GitHub (Selective Push)

```mermaid
flowchart TD
    Start((Bắt đầu)) --> OpenPush[Mở kho đích trong tab GitHub và chọn Push]
    OpenPush --> CheckPerm{Có quyền Write/Admin và kho không bị archived?}
    CheckPerm -- Không --> NoPerm[Ẩn/Chặn thao tác Push và báo lý do]
    NoPerm --> EndFail((Kết thúc))
    CheckPerm -- Có --> PickSrc[Chọn thư mục Git nguồn và nhánh đích trên GitHub]
    PickSrc --> Preview[Gọi POST /api/github/push-preview nạp ref tạm và so sánh]
    Preview --> SelectFiles[Chọn chế độ 1 tệp / Nhiều tệp / Toàn bộ và sửa thông điệp commit]
    SelectFiles --> Submit[Gửi yêu cầu POST /api/github/push kèm SHA bản xem trước]
    Submit --> CheckLock{Khóa ghi phiên desktop đang rảnh?}
    CheckLock -- Đang bận --> Err409[Trả mã 409 báo đang có thao tác ghi khác]
    Err409 --> EndFail
    CheckLock -- Rảnh --> CheckSha{SHA nhánh đích khớp bản xem trước?}
    CheckSha -- Không khớp --> ReloadPreview[Yêu cầu tải lại bản xem trước để xác nhận]
    ReloadPreview --> Preview
    CheckSha -- Khớp --> CreateCommit[Tạo commit riêng chỉ gồm tệp chọn và đẩy lên nhánh đích]
    CreateCommit --> PushOk{GitHub chấp nhận?}
    PushOk -- Lỗi quyền/hook --> ShowErr[Hiển thị chi tiết lỗi từ Git/GitHub, giữ nguyên repo cục bộ]
    ShowErr --> EndFail
    PushOk -- Thành công --> Cleanup[Dọn ref tạm, nhả khóa ghi và báo Push thành công]
    Cleanup --> EndOk((Kết thúc thành công))
```

---

## Hình 3.8: Biểu đồ tuần tự — Chỉnh sửa tệp, Stage và Commit cục bộ

```mermaid
sequenceDiagram
    actor User as Người dùng cục bộ
    participant UI as Frontend (HTML/JS)
    participant Guard as RequestGuard / Router
    participant API as Backend PHP (Files / WorkingTree)
    participant Git as Hệ thống tệp & Git CLI

    User->>UI: Chọn tệp ở Explorer, sửa mã và bấm Lưu (Ctrl+S)
    UI->>Guard: POST /api/file/save (cwd, path, content)
    Guard->>API: Xác thực localhost & phiên desktop hợp lệ
    API->>Git: Kiểm tra đường dẫn an toàn, ≤ 512 KiB, ghi tệp với LOCK_EX
    Git-->>API: Lưu tệp thành công
    API-->>UI: 200 OK (nội dung đã lưu)
    UI->>UI: Tô màu cú pháp lại, xóa cache Blame & gọi tải trạng thái Changes

    User->>UI: Chọn Stage / Add tất cả, nhập thông điệp và bấm Commit
    UI->>Guard: POST /api/add & POST /api/commit
    Guard->>API: Chuyển tiếp yêu cầu sau khi lấy khóa ghi
    API->>Git: Kiểm tra user.name/email, chạy git add & git commit
    Git-->>API: Trả về mã SHA commit mới
    API-->>UI: 200 OK (kết quả commit)
    UI-->>User: Cập nhật danh sách Changes và Lịch sử commit
```

---

## Hình 3.9: Biểu đồ tuần tự — Đẩy mã nguồn chọn lọc lên nhánh đích trên GitHub

```mermaid
sequenceDiagram
    actor User as Cộng tác viên / Owner
    participant UI as Frontend (Tab GitHub)
    participant API as Backend PHP (PushController)
    participant Git as Git CLI cục bộ
    participant GH as GitHub API / Remote

    User->>UI: Chọn thư mục nguồn & nhánh đích trên kho GitHub
    UI->>API: POST /api/github/push-preview
    API->>GH: Fetch trạng thái nhánh đích vào ref tạm ngẫu nhiên
    GH-->>API: Trả về snapshot & SHA nhánh đích
    API->>Git: So sánh commit nguồn với snapshot nhánh đích
    Git-->>API: Danh sách tệp khác biệt
    API-->>UI: Trả về bản xem trước + targetSha (dọn ref tạm)

    User->>UI: Tích chọn 1 / Nhiều / Toàn bộ tệp và bấm Gửi
    UI->>API: POST /api/github/push (files, message, targetSha)
    API->>GH: Kiểm tra quyền ghi & đối chiếu SHA nhánh đích hiện tại
    alt SHA thay đổi
        API-->>UI: 409 Conflict (yêu cầu tải lại bản xem trước)
    else SHA khớp
        API->>Git: Tạo commit mới chỉ chứa các tệp đã chọn (không đổi worktree/index)
        API->>GH: Đẩy commit lên nhánh đích (không force push)
        GH-->>API: Xác nhận đẩy thành công
        API-->>UI: 200 OK (kết quả Push)
        UI-->>User: Thông báo thành công
    end
```

---

## Hình 3.10: Kiến trúc tổng thể hệ thống Git GUI

```mermaid
flowchart TB
    subgraph Client["Tầng hiển thị (Desktop / Trình duyệt cục bộ)"]
        WV["Cửa sổ Desktop Tauri (WebViewGTK / WebView2)\nhoặc Trình duyệt Web cục bộ"]
        FE["Frontend (HTML5 / CSS3 / Vanilla JS / Canvas 2D)\nDracula Theme + VS Code Icons\n(git/ | github/ | code-analysis/ | machine/ | shared/)"]
        WV --> FE
    end

    subgraph Backend["Tầng xử lý Backend (PHP 8.2+ thuần — 127.0.0.1)"]
        RG["Router & RequestGuard\n(Chặn cross-origin, xác thực X-Git-Gui-Desktop, khóa ghi 409)"]
        AC["ApiController (65 REST API / 19 Controllers)"]
        subgraph Domains["Các miền nghiệp vụ (Domain Services)"]
            D1["Git\n(WorkingTree, History, RepositoryFiles)"]
            D2["GitHub\n(Auth, Repository, Branches, Issues, Forks, Push)"]
            D3["CodeAnalysis\n(Scan, References, Sql, Graph, Export)"]
            D4["Machine\n(PathGuard, Directories)"]
        end
        RG --> AC
        AC --> D1
        AC --> D2
        AC --> D3
        AC --> D4
    end

    subgraph Infra["Tầng hệ thống & Dịch vụ ngoài"]
        GCLI["Git CLI cục bộ\n(Ưu tiên PATH, dự phòng bản đóng gói)"]
        GHAPI["GitHub REST API & GitHub CLI (gh)"]
        OSFS["Hệ thống tệp cục bộ (.git, mã nguồn, cấu hình)\n& Hộp thoại hệ điều hành (Zenity/Explorer)"]
    end

    FE -- "HTTP JSON (localhost)" --> RG
    D1 --> GCLI
    D1 --> OSFS
    D2 --> GHAPI
    D2 --> GCLI
    D3 --> OSFS
    D4 --> OSFS
```
