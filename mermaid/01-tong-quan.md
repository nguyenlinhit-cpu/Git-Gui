# Sơ đồ Use Case Tổng quan — Hệ thống Git GUI

Sơ đồ dưới đây trình bày góc nhìn tổng thể toàn bộ hệ thống **Git GUI**, chia thành 3 phân hệ nghiệp vụ chính (**Git Local & Thư mục máy**, **GitHub trực tuyến**, **Phân tích Mã nguồn**) cùng mối liên hệ với các tác nhân ngoài.

```mermaid
flowchart LR
    %% ===== TÁC NHÂN CHÍNH =====
    User["👤 Người dùng"]
    GHUser["👤 Người dùng GitHub"]
    Admin["👤 Chủ sở hữu / Admin Repo"]

    GHUser -->|kế thừa| User
    Admin -->|kế thừa| GHUser

    %% ===== BIÊN GIỚI HỆ THỐNG =====
    subgraph System["Hệ thống Git GUI"]
        direction TB

        subgraph SubLocal["1. Git Local & Thư mục máy"]
            direction TB
            UC_L1(["Mở, duyệt và khởi tạo repository"])
            UC_L2(["Cấu hình danh tính Git"])
            UC_L3(["Xem trạng thái, stage và tạo commit"])
            UC_L4(["Xem, chỉnh sửa mã nguồn và Blame"])
            UC_L5(["Xem lịch sử commit và so sánh Diff"])
            UC_L6(["Khôi phục tệp / thư mục về commit cũ"])
        end

        subgraph SubGH["2. GitHub trực tuyến"]
            direction TB
            UC_G1(["Đăng nhập / đăng xuất GitHub"])
            UC_G2(["Tìm kiếm, tạo, xem và tải repository"])
            UC_G3(["Xem lịch sử commit và chi tiết Diff GitHub"])
            UC_G4(["Quản lý nhánh và tạo Fork"])
            UC_G5(["Quản lý Issue, bình luận và Labels"])
            UC_G6(["Push các tệp đã chọn lên GitHub"])
            UC_G7(["Quản lý cộng tác viên và lời mời"])
        end

        subgraph SubAna["3. Phân tích Mã nguồn (Constellation)"]
            direction TB
            UC_A1(["Quét thư mục dự án hoặc mở dự án mẫu"])
            UC_A2(["Xem, lọc, tìm kiếm và điều hướng đồ thị mã nguồn"])
            UC_A3(["Xem code, lần theo liên kết và sửa mô phỏng"])
            UC_A4(["Xuất sơ đồ ra HTML offline hoặc ảnh PNG"])
        end
    end

    %% ===== TÁC NHÂN NGOÀI =====
    OS["💻 Hệ điều hành"]
    GitCLI["⚙️ Git CLI cục bộ"]
    GHAPI["☁️ GitHub API / CLI"]

    %% ===== LIÊN KẾT TÁC NHÂN CHÍNH =====
    User --- UC_L1
    User --- UC_L2
    User --- UC_L3
    User --- UC_L4
    User --- UC_L5
    User --- UC_L6

    User --- UC_A1
    User --- UC_A2
    User --- UC_A3
    User --- UC_A4

    GHUser --- UC_G1
    GHUser --- UC_G2
    GHUser --- UC_G3
    GHUser --- UC_G4
    GHUser --- UC_G5
    GHUser --- UC_G6

    Admin --- UC_G7

    %% ===== LIÊN KẾT TÁC NHÂN NGOÀI =====
    UC_L1 --- OS
    UC_L1 --- GitCLI
    UC_L2 --- GitCLI
    UC_L3 --- GitCLI
    UC_L4 --- OS
    UC_L4 --- GitCLI
    UC_L5 --- GitCLI
    UC_L6 --- GitCLI

    UC_G1 --- GHAPI
    UC_G1 --- OS
    UC_G2 --- GHAPI
    UC_G2 --- GitCLI
    UC_G3 --- GHAPI
    UC_G4 --- GHAPI
    UC_G5 --- GHAPI
    UC_G6 --- GitCLI
    UC_G6 --- GHAPI
    UC_G7 --- GHAPI

    UC_A1 --- OS
    UC_A4 --- OS

    %% ===== PHONG CÁCH =====
    classDef actor fill:#e8f1fb,stroke:#1d4ed8,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef extActor fill:#f1f5f9,stroke:#475569,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef usecase fill:#ffffff,stroke:#2563eb,stroke-width:1.5px,color:#0f172a

    class User,GHUser,Admin actor
    class OS,GitCLI,GHAPI extActor
    class UC_L1,UC_L2,UC_L3,UC_L4,UC_L5,UC_L6,UC_G1,UC_G2,UC_G3,UC_G4,UC_G5,UC_G6,UC_G7,UC_A1,UC_A2,UC_A3,UC_A4 usecase
```

## Ghi chú phân quyền & phạm vi

- Mọi thao tác **Git Local** và **Phân tích Mã nguồn** hoạt động hoàn toàn cục bộ, chịu kiểm soát đường dẫn `allowed_roots` và bảo vệ `localhost` (`RequestGuard`).
- Các thao tác ghi trên **GitHub** (Push, quản lý nhánh, nhãn, Issue metadata, quản lý cộng tác viên) được kiểm tra lại quyền thật tại backend và chịu ràng buộc bởi chính sách repository (archived, branch protection, tổ chức).
- Xem chi tiết từng phân hệ tại các tệp `02-git-local.md` đến `05-phan-tich-ma-nguon.md`.
