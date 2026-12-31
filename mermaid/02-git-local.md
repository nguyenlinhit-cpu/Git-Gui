# Sơ đồ Use Case — Phân hệ Git Local & Thư mục máy

Sơ đồ chi tiết toàn bộ ca sử dụng của phân hệ **Git Local** và **Machine/Directories** (ứng với các controller `EnvironmentController`, `WorkingTreeController`, `HistoryController`, `FilesController` và `DirectoriesController`).

```mermaid
flowchart LR
    %% ===== TÁC NHÂN =====
    User["👤 Người dùng"]

    subgraph GitLocal["Phân hệ Git Local & Thư mục máy"]
        direction TB

        subgraph GrpEnv["1. Môi trường & Repository"]
            UC_Check(["Kiểm tra môi trường Git và mở repo"])
            UC_PickNative(["Chọn thư mục bằng hộp thoại hệ điều hành"])
            UC_BrowseWeb(["Duyệt thư mục qua hộp thoại web"])
            UC_Guard(["Kiểm tra phạm vi thư mục được phép"])
            UC_Init(["Khởi tạo Git repository"])
            UC_InitAdd(["Stage toàn bộ tệp sau khi init"])
            UC_Identity(["Xem và cấu hình danh tính Git"])
        end

        subgraph GrpWork["2. Quản lý thay đổi & Commit"]
            UC_Status(["Xem trạng thái thay đổi"])
            UC_StageOne(["Stage từng tệp"])
            UC_StageAll(["Stage tất cả tệp"])
            UC_Commit(["Tạo commit mới"])
        end

        subgraph GrpFiles["3. Duyệt, đọc, sửa mã nguồn & Blame"]
            UC_Explorer(["Duyệt và tìm tệp trong cây Explorer"])
            UC_ReadCode(["Xem mã nguồn có tô màu cú pháp"])
            UC_Blame(["Xem lịch sử tác giả từng dòng - Blame"])
            UC_EditSave(["Chỉnh sửa và lưu tệp trực tiếp"])
        end

        subgraph GrpHistory["4. Lịch sử, So sánh & Khôi phục"]
            UC_Log(["Xem lịch sử commit và tải thêm"])
            UC_Diff(["So sánh thay đổi - Diff"])
            UC_DiffPage(["Thu gọn và phân trang diff lớn"])
            UC_Restore(["Khôi phục tệp / thư mục về commit cũ"])
            UC_RestoreCheck(["Xác nhận và kiểm tra an toàn khôi phục"])
        end
    end

    OS["💻 Hệ điều hành"]
    GitCLI["⚙️ Git CLI cục bộ"]

    %% ===== LIÊN KẾT NGƯỜI DÙNG =====
    User --- UC_Check
    User --- UC_Init
    User --- UC_Identity
    User --- UC_Status
    User --- UC_StageOne
    User --- UC_StageAll
    User --- UC_Commit
    User --- UC_Explorer
    User --- UC_ReadCode
    User --- UC_Blame
    User --- UC_Log
    User --- UC_Diff
    User --- UC_Restore

    %% ===== INCLUDE & EXTEND =====
    UC_Check -.->|include| UC_Guard
    UC_PickNative -.->|extend| UC_Check
    UC_BrowseWeb -.->|extend| UC_Check
    UC_BrowseWeb -.->|include| UC_Guard

    UC_Init -.->|include| UC_Guard
    UC_InitAdd -.->|extend| UC_Init

    UC_Commit -.->|include| UC_Identity
    UC_Commit -.->|include| UC_Status

    UC_ReadCode -.->|extend| UC_Explorer
    UC_Blame -.->|extend| UC_ReadCode
    UC_EditSave -.->|extend| UC_ReadCode
    UC_EditSave -.->|include| UC_Status

    UC_Diff -.->|extend| UC_Log
    UC_DiffPage -.->|extend| UC_Diff

    UC_Restore -.->|include| UC_RestoreCheck

    %% ===== TÁC NHÂN NGOÀI =====
    UC_PickNative --- OS
    UC_BrowseWeb --- OS
    UC_EditSave --- OS
    UC_Check --- GitCLI
    UC_Init --- GitCLI
    UC_Identity --- GitCLI
    UC_Status --- GitCLI
    UC_StageOne --- GitCLI
    UC_StageAll --- GitCLI
    UC_Commit --- GitCLI
    UC_Explorer --- GitCLI
    UC_Blame --- GitCLI
    UC_Log --- GitCLI
    UC_Diff --- GitCLI
    UC_Restore --- GitCLI

    %% ===== PHONG CÁCH =====
    classDef actor fill:#e8f1fb,stroke:#1d4ed8,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef extActor fill:#f1f5f9,stroke:#475569,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef usecase fill:#ffffff,stroke:#2563eb,stroke-width:1.5px,color:#0f172a

    class User actor
    class OS,GitCLI extActor
    class UC_Check,UC_PickNative,UC_BrowseWeb,UC_Guard,UC_Init,UC_InitAdd,UC_Identity,UC_Status,UC_StageOne,UC_StageAll,UC_Commit,UC_Explorer,UC_ReadCode,UC_Blame,UC_EditSave,UC_Log,UC_Diff,UC_DiffPage,UC_Restore,UC_RestoreCheck usecase
```

## Ánh xạ API chính

| Nhóm Use Case | Endpoint liên quan |
|---|---|
| Môi trường & chọn thư mục | `GET /api/check`, `GET /api/browse`, `POST /api/pick-folder`, `POST /api/init`, `GET/POST /api/identity` |
| Thay đổi & Commit | `GET /api/status`, `POST /api/add`, `POST /api/commit` |
| Explorer, Code, Sửa tệp & Blame | `GET /api/explorer`, `POST /api/file/save`, `GET /api/blame` |
| Lịch sử, Diff & Khôi phục | `GET /api/log`, `GET /api/diff`, `POST /api/restore` |

## Quy tắc nghiệp vụ nổi bật

- **Commit**: Chỉ thực hiện được khi đã cấu hình `user.name`/`user.email`, có ít nhất một tệp đã stage và nội dung commit không rỗng.
- **Chỉnh sửa tệp**: Chặn path traversal, symlink, tệp binary/NUL, UTF-8 lỗi, tệp > 512 KiB, `.git/*` và tệp bị ignore; ghi bằng `LOCK_EX`, sau đó làm mới trạng thái Git và cache Blame.
- **Khôi phục**: Hỗ trợ 1 tệp, nhiều tệp/thư mục hoặc toàn bộ repo; từ chối cả nhóm nếu có tệp đang chứa thay đổi chưa commit hoặc không tồn tại ở commit đích.
