# Sơ đồ Use Case — Phân hệ Phân tích Mã nguồn (Codebase Constellation)

Sơ đồ chi tiết các ca sử dụng của công cụ **Phân tích Mã nguồn (Codebase Constellation)** tích hợp trong tab **Analysis** (ứng với `AnalysisController` và `frontend/public/code-analysis/`).

```mermaid
flowchart LR
    %% ===== TÁC NHÂN =====
    User["👤 Người dùng"]

    subgraph CodeAnalysis["Phân hệ Phân tích Mã nguồn (Codebase Constellation)"]
        direction TB

        subgraph GrpInput["1. Nạp nguồn dữ liệu"]
            UC_ScanRepo(["Quét thư mục repository đang mở hoặc nhập đường dẫn"])
            UC_DropFolder(["Kéo-thả thư mục dự án từ máy tính"])
            UC_LoadDemo(["Mở dự án mẫu - Demo"])
            UC_Analyze(["Phân tích cây thư mục và liên kết mã nguồn"])
            UC_PathCheck(["Kiểm tra đường dẫn hợp lệ và lọc tệp binary / build"])
        end

        subgraph GrpGraph["2. Khám phá & Điều hướng đồ thị"]
            UC_ViewGraph(["Xem sơ đồ kiến trúc trên Canvas và thống kê"])
            UC_Navigate(["Zoom, Pan, Vừa màn hình và điều hướng Minimap"])
            UC_Filter(["Tìm kiếm tệp và lọc theo ngôn ngữ / lớp hiển thị"])
            UC_TreeToggle(["Thu gọn / mở rộng nhánh cây thư mục trên đồ thị"])
        end

        subgraph GrpInspector["3. Thanh tra mã nguồn & Chỉnh sửa mô phỏng"]
            UC_Inspect(["Mở Inspector xem mã nguồn và danh sách liên kết"])
            UC_FollowLink(["Lần theo liên kết gọi đi / được gọi tới đúng dòng mã"])
            UC_SimEdit(["Sửa mã nguồn mô phỏng trong Inspector"])
            UC_SimCrud(["Tạo, đổi tên hoặc xóa tệp / thư mục mô phỏng"])
        end

        subgraph GrpExport["4. Xuất sơ đồ"]
            UC_ExportHtml(["Xuất 1 tệp HTML tự chạy offline"])
            UC_ExportWeb(["Xuất bộ tệp index.html + styles.css + diagram.js"])
            UC_ExportPng(["Xuất ảnh PNG khung sơ đồ hiện tại"])
        end
    end

    OS["💻 Hệ điều hành"]

    %% ===== LIÊN KẾT NGƯỜI DÙNG =====
    User --- UC_ScanRepo
    User --- UC_DropFolder
    User --- UC_LoadDemo
    User --- UC_ViewGraph
    User --- UC_Navigate
    User --- UC_Filter
    User --- UC_TreeToggle
    User --- UC_Inspect
    User --- UC_SimEdit
    User --- UC_SimCrud
    User --- UC_ExportHtml
    User --- UC_ExportWeb
    User --- UC_ExportPng

    %% ===== INCLUDE & EXTEND =====
    UC_ScanRepo -.->|include| UC_PathCheck
    UC_ScanRepo -.->|include| UC_Analyze
    UC_DropFolder -.->|include| UC_Analyze
    UC_LoadDemo -.->|include| UC_Analyze

    UC_FollowLink -.->|extend| UC_Inspect
    UC_SimEdit -.->|include| UC_Analyze
    UC_SimCrud -.->|include| UC_Analyze

    %% ===== TÁC NHÂN NGOÀI =====
    UC_ScanRepo --- OS
    UC_DropFolder --- OS
    UC_ExportHtml --- OS
    UC_ExportWeb --- OS
    UC_ExportPng --- OS

    %% ===== PHONG CÁCH =====
    classDef actor fill:#e8f1fb,stroke:#1d4ed8,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef extActor fill:#f1f5f9,stroke:#475569,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef usecase fill:#ffffff,stroke:#2563eb,stroke-width:1.5px,color:#0f172a

    class User actor
    class OS extActor
    class UC_ScanRepo,UC_DropFolder,UC_LoadDemo,UC_Analyze,UC_PathCheck,UC_ViewGraph,UC_Navigate,UC_Filter,UC_TreeToggle,UC_Inspect,UC_FollowLink,UC_SimEdit,UC_SimCrud,UC_ExportHtml,UC_ExportWeb,UC_ExportPng usecase
```

## Ánh xạ API chính

| Nhóm Use Case | Endpoint liên quan |
|---|---|
| Nạp dữ liệu & Quét | `GET /api/analysis/demo`, `GET /api/analysis/scan` |
| Phân tích lại đồ thị (kéo-thả / chỉnh sửa mô phỏng) | `POST /api/analysis/analyze` |
| Xuất bản HTML offline / bộ web | `POST /api/analysis/export` |

## Ghi chú kỹ thuật

- **Phạm vi phân tích liên kết**: PHP (`include`/`require`/`use`), JavaScript (`import` và lời gọi toàn cục), HTML/CSS (tài nguyên, form, `fetch`/API/route) và SQL (bảng, view, khóa ngoại, truy vấn tham chiếu bảng).
- **An toàn dữ liệu**: Các thao tác chỉnh sửa code, tạo/đổi tên/xóa tệp và thư mục trong **Codebase Constellation** chỉ thay đổi **workspace mô phỏng** trong bộ nhớ để phân tích lại đồ thị, **không tự ghi lên tệp repository thật trên đĩa**.
- **Hiệu năng đồ thị lớn**: Tự động tắt mô phỏng vật lý `O(n²)` khi vượt 500 node và bỏ vẽ các phần tử ngoài khung nhìn để giữ tương tác mượt mà.
