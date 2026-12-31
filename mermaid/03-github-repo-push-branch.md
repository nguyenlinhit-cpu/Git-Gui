# Sơ đồ Use Case — GitHub: Xác thực, Repository, Nhánh, Fork & Push

Sơ đồ chi tiết các ca sử dụng cốt lõi trên phân hệ **GitHub** gồm đăng nhập, tìm kiếm/tạo/duyệt repository, tải mã nguồn, xem lịch sử commit, tạo Fork, quản lý nhánh và Push các tệp đã chọn.

```mermaid
flowchart LR
    %% ===== TÁC NHÂN =====
    GHUser["👤 Người dùng GitHub"]
    Collab["👤 Cộng tác viên (Write)"]
    Owner["👤 Chủ sở hữu / Admin"]

    Collab -->|kế thừa| GHUser
    Owner -->|kế thừa| Collab

    subgraph GitHubCore["Phân hệ GitHub — Xác thực, Repository, Nhánh, Fork & Push"]
        direction TB

        subgraph GrpAuth["1. Xác thực phiên GitHub"]
            UC_DeviceLogin(["Đăng nhập qua OAuth Device Flow"])
            UC_PatLogin(["Đăng nhập bằng Token PAT"])
            UC_SyncId(["Đồng bộ tên & email sang Git config"])
            UC_Logout(["Đăng xuất phiên GitHub"])
        end

        subgraph GrpRepo["2. Danh sách, Khám phá & Tạo Repository"]
            UC_ListRepos(["Xem và lọc danh sách repository"])
            UC_Discover(["Tìm repo, tài khoản hoặc dán link GitHub"])
            UC_Profile(["Xem hồ sơ và repo công khai của tài khoản khác"])
            UC_CreateRepo(["Tạo repository mới trên GitHub"])
        end

        subgraph GrpBrowse["3. Duyệt Repo, Tải mã & Lịch sử Commit"]
            UC_OpenRepo(["Xem cây tệp, mã nguồn, README và Giấy phép"])
            UC_Clone(["Clone nhánh vào thư mục Downloads"])
            UC_Zip(["Tải mã nguồn dạng ZIP"])
            UC_GHHistory(["Xem danh sách commit theo nhánh, tác giả, ngày"])
            UC_CommitChecks(["Xem trạng thái Checks và chữ ký Verified"])
            UC_CommitDiff(["Xem chi tiết commit Diff và Browse files theo SHA"])
        end

        subgraph GrpFork["4. Fork Repository"]
            UC_Fork(["Tạo Fork sang tài khoản cá nhân hoặc tổ chức"])
            UC_ForkPoll(["Kiểm tra trạng thái sẵn sàng của Fork"])
        end

        subgraph GrpBranch["5. Quản lý nhánh GitHub"]
            UC_BranchList(["Xem và tìm kiếm danh sách nhánh"])
            UC_BranchCreate(["Tạo nhánh mới từ nhánh gốc"])
            UC_BranchMerge(["Gộp nhánh nguồn vào nhánh đích"])
            UC_BranchRenameDel(["Đổi tên hoặc xóa nhánh thường"])
            UC_BranchDefault(["Đặt nhánh mặc định / đổi tên nhánh bảo vệ"])
        end

        subgraph GrpPush["6. Push tệp đã chọn lên GitHub"]
            UC_Push(["Push tệp đã chọn lên nhánh đích"])
            UC_PushSource(["Chọn thư mục Git nguồn và nhánh đích"])
            UC_PushPreview(["Xem trước tệp khác biệt - 1 / Nhiều / Toàn bộ"])
        end
    end

    OS["💻 Hệ điều hành"]
    GitCLI["⚙️ Git CLI cục bộ"]
    GHAPI["☁️ GitHub API / CLI"]

    %% ===== LIÊN KẾT TÁC NHÂN =====
    GHUser --- UC_DeviceLogin
    GHUser --- UC_PatLogin
    GHUser --- UC_Logout
    GHUser --- UC_ListRepos
    GHUser --- UC_Discover
    GHUser --- UC_CreateRepo
    GHUser --- UC_OpenRepo
    GHUser --- UC_GHHistory
    GHUser --- UC_Fork

    Collab --- UC_BranchList
    Collab --- UC_BranchCreate
    Collab --- UC_BranchMerge
    Collab --- UC_BranchRenameDel
    Collab --- UC_Push

    Owner --- UC_BranchDefault

    %% ===== INCLUDE & EXTEND =====
    UC_SyncId -.->|extend| UC_DeviceLogin
    UC_SyncId -.->|extend| UC_PatLogin

    UC_Profile -.->|extend| UC_Discover
    UC_OpenRepo -.->|extend| UC_ListRepos
    UC_OpenRepo -.->|extend| UC_Discover

    UC_Clone -.->|extend| UC_OpenRepo
    UC_Zip -.->|extend| UC_OpenRepo

    UC_CommitChecks -.->|extend| UC_GHHistory
    UC_CommitDiff -.->|extend| UC_GHHistory

    UC_Fork -.->|include| UC_ForkPoll

    UC_Push -.->|include| UC_PushSource
    UC_Push -.->|include| UC_PushPreview

    %% ===== TÁC NHÂN NGOÀI =====
    UC_DeviceLogin --- OS
    UC_DeviceLogin --- GHAPI
    UC_PatLogin --- GHAPI
    UC_Logout --- GHAPI
    UC_ListRepos --- GHAPI
    UC_Discover --- GHAPI
    UC_CreateRepo --- GHAPI
    UC_OpenRepo --- GHAPI
    UC_Clone --- GitCLI
    UC_Clone --- OS
    UC_Zip --- GHAPI
    UC_Zip --- OS
    UC_GHHistory --- GHAPI
    UC_CommitDiff --- GHAPI
    UC_Fork --- GHAPI
    UC_BranchList --- GHAPI
    UC_BranchCreate --- GHAPI
    UC_BranchMerge --- GHAPI
    UC_BranchRenameDel --- GHAPI
    UC_BranchDefault --- GHAPI
    UC_Push --- GitCLI
    UC_Push --- GHAPI

    %% ===== PHONG CÁCH =====
    classDef actor fill:#e8f1fb,stroke:#1d4ed8,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef extActor fill:#f1f5f9,stroke:#475569,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef usecase fill:#ffffff,stroke:#2563eb,stroke-width:1.5px,color:#0f172a

    class GHUser,Collab,Owner actor
    class OS,GitCLI,GHAPI extActor
    class UC_DeviceLogin,UC_PatLogin,UC_SyncId,UC_Logout,UC_ListRepos,UC_Discover,UC_Profile,UC_CreateRepo,UC_OpenRepo,UC_Clone,UC_Zip,UC_GHHistory,UC_CommitChecks,UC_CommitDiff,UC_Fork,UC_ForkPoll,UC_BranchList,UC_BranchCreate,UC_BranchMerge,UC_BranchRenameDel,UC_BranchDefault,UC_Push,UC_PushSource,UC_PushPreview usecase
```

## Ánh xạ API chính

| Nhóm Use Case | Endpoint liên quan |
|---|---|
| Xác thực | `GET /api/github/status`, `POST /api/github/login`, `POST /api/github/logout`, `POST /api/github/device/start\|poll\|cancel` |
| Danh sách, Khám phá & Tạo repo | `GET /api/github/repos`, `GET /api/github/discover`, `GET /api/github/profile`, `GET /api/github/repo-options`, `POST /api/github/create` |
| Duyệt repo & tải mã | `GET /api/github/repo`, `GET /api/github/file`, `POST /api/github/clone`, `GET /api/github/zip` |
| Lịch sử commit GitHub | `GET /api/github/history-options`, `GET /api/github/commits`, `GET /api/github/commit`, `GET /api/github/commit-checks` |
| Fork | `GET /api/github/fork-options`, `POST /api/github/forks/create`, `GET /api/github/forks/status` |
| Nhánh | `GET /api/github/branches`, `POST /api/github/branches/create\|merge\|rename\|delete\|default` |
| Push | `GET /api/github/push-status`, `POST /api/github/push-preview`, `POST /api/github/push` |

## Quy tắc nghiệp vụ nổi bật

- **Push tệp đã chọn**: Tạo một commit mới trên nhánh đích từ đúng các tệp đã chọn trong commit nguồn, giữ nguyên lịch sử nhánh đích và trạng thái local; nếu nhánh đích thay đổi sau bản xem trước sẽ yêu cầu tải lại xác nhận; cần scope `workflow` nếu gửi tệp trong `.github/workflows/*`.
- **Fork & Sidebar**: Khi xem repository của tài khoản khác, sidebar hiển thị **Issue** và **Fork** (repo cộng tác có quyền ghi vẫn có thể mở Push khi `canPush = true`).
