# Sơ đồ Use Case — GitHub: Issue, Nhãn (Labels) & Cộng tác viên

Sơ đồ chi tiết các ca sử dụng cộng tác trên repository GitHub gồm quản lý **Issues**, thảo luận bình luận **Markdown**, quản lý **Labels** và quản lý **Collaborators** (ứng với `IssuesController`, `DiscussionController`, `LabelsController`, `CollaboratorsController`).

```mermaid
flowchart LR
    %% ===== TÁC NHÂN =====
    GHUser["👤 Người dùng GitHub"]
    Collab["👤 Cộng tác viên (Write)"]
    Owner["👤 Chủ sở hữu Repo (Owner/Admin)"]

    Collab -->|kế thừa| GHUser
    Owner -->|kế thừa| Collab

    subgraph GitHubCollab["Phân hệ GitHub — Issues, Labels & Collaborators"]
        direction TB

        subgraph GrpIssue["1. Quản lý Issue & Thảo luận"]
            UC_IssueList(["Xem, tìm kiếm và lọc danh sách Issue"])
            UC_IssueDetail(["Xem chi tiết Issue và dòng thời gian hoạt động"])
            UC_IssueCreate(["Tạo Issue mới"])
            UC_IssueComment(["Thêm bình luận Markdown"])
            UC_MdPreview(["Xem trước Markdown GFM an toàn"])
            UC_IssueEdit(["Sửa nội dung và đóng / mở lại Issue"])
            UC_IssueStatus(["Đổi trạng thái planning và đóng Done / Not planned / Duplicate"])
            UC_IssueSidebar(["Chỉnh sửa Sidebar: Assignees, Labels, Type"])
        end

        subgraph GrpLabel["2. Quản lý Nhãn - Labels"]
            UC_LabelList(["Xem, tìm kiếm và lọc Labels Active / Archived"])
            UC_LabelCrud(["Tạo và chỉnh sửa tên, màu, mô tả Label"])
            UC_LabelArchive(["Archive / Unarchive Label"])
            UC_LabelDelete(["Xóa Label có xác nhận"])
        end

        subgraph GrpCollab["3. Quản lý Cộng tác viên - Manage Collaborators"]
            UC_CollabList(["Xem danh sách thành viên và lời mời đang chờ"])
            UC_CollabInvite(["Mời cộng tác viên với quyền Write"])
            UC_CollabRemove(["Gỡ quyền cộng tác viên trực tiếp"])
            UC_CollabCancel(["Hủy lời mời đang chờ"])
        end
    end

    GHAPI["☁️ GitHub API / CLI"]

    %% ===== LIÊN KẾT NGƯỜI DÙNG GITHUB =====
    GHUser --- UC_IssueList
    GHUser --- UC_IssueDetail
    GHUser --- UC_IssueCreate
    GHUser --- UC_IssueComment
    GHUser --- UC_LabelList

    %% ===== LIÊN KẾT CỘNG TÁC VIÊN =====
    Collab --- UC_IssueEdit
    Collab --- UC_LabelCrud
    Collab --- UC_LabelArchive
    Collab --- UC_LabelDelete

    %% ===== LIÊN KẾT CHỦ SỞ HỮU / ADMIN =====
    Owner --- UC_IssueStatus
    Owner --- UC_IssueSidebar
    Owner --- UC_CollabList
    Owner --- UC_CollabInvite
    Owner --- UC_CollabRemove
    Owner --- UC_CollabCancel

    %% ===== INCLUDE & EXTEND =====
    UC_IssueDetail -.->|extend| UC_IssueList
    UC_IssueComment -.->|extend| UC_IssueDetail
    UC_MdPreview -.->|extend| UC_IssueCreate
    UC_MdPreview -.->|extend| UC_IssueComment
    UC_IssueStatus -.->|extend| UC_IssueEdit

    %% ===== TÁC NHÂN NGOÀI =====
    UC_IssueList --- GHAPI
    UC_IssueDetail --- GHAPI
    UC_IssueCreate --- GHAPI
    UC_IssueComment --- GHAPI
    UC_MdPreview --- GHAPI
    UC_IssueEdit --- GHAPI
    UC_IssueStatus --- GHAPI
    UC_IssueSidebar --- GHAPI
    UC_LabelList --- GHAPI
    UC_LabelCrud --- GHAPI
    UC_LabelArchive --- GHAPI
    UC_LabelDelete --- GHAPI
    UC_CollabList --- GHAPI
    UC_CollabInvite --- GHAPI
    UC_CollabRemove --- GHAPI
    UC_CollabCancel --- GHAPI

    %% ===== PHONG CÁCH =====
    classDef actor fill:#e8f1fb,stroke:#1d4ed8,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef extActor fill:#f1f5f9,stroke:#475569,stroke-width:2px,color:#0f172a,font-weight:bold
    classDef usecase fill:#ffffff,stroke:#2563eb,stroke-width:1.5px,color:#0f172a

    class GHUser,Collab,Owner actor
    class GHAPI extActor
    class UC_IssueList,UC_IssueDetail,UC_IssueCreate,UC_IssueComment,UC_MdPreview,UC_IssueEdit,UC_IssueStatus,UC_IssueSidebar,UC_LabelList,UC_LabelCrud,UC_LabelArchive,UC_LabelDelete,UC_CollabList,UC_CollabInvite,UC_CollabRemove,UC_CollabCancel usecase
```

## Ánh xạ API chính

| Nhóm Use Case | Endpoint liên quan |
|---|---|
| Issues & Thảo luận | `GET /api/github/issues`, `GET /api/github/issue`, `GET /api/github/issues/options`, `POST /api/github/issues/create`, `POST /api/github/issues/update`, `GET /api/github/issues/activity`, `POST /api/github/issues/comment`, `POST /api/github/issues/preview` |
| Labels | `GET /api/github/labels`, `POST /api/github/labels/create\|update\|delete` |
| Collaborators | `GET /api/github/collaborators`, `POST /api/github/collaborators/add\|remove`, `POST /api/github/collaborators/invitations/cancel` |

## Quy tắc phân quyền nổi bật

- **Sidebar chi tiết Issue** (`Assignees`, `Labels`, `Type`, `Participants`) và menu mũi tên cạnh **Close issue** (`Draft`/`Backlog`/`Todo`/`In progress`/`In review` và `Done`/`Not planned`/`Duplicate`) chỉ hiển thị và cho phép thao tác khi tài khoản đăng nhập trùng **owner** của repository.
- **Tác giả Issue** cũng có thể sửa hoặc đóng/mở lại Issue của chính mình theo chính sách của GitHub (kiểm tra lại tại backend).
- **Collaborators**: Chỉ tài khoản có quyền admin/owner mới được xem/mời/gỡ/hủy lời mời; hệ thống chặn gỡ owner hoặc chính tài khoản đang đăng nhập và chỉ cho xem khi repository ở trạng thái archived.
