---
name: comment
description: Dùng khi cần viết hoặc cập nhật comment cho code, giải thích file và từng hàm bằng lời đời thường để người không biết code cũng hiểu.
---

# Comment code

Mục tiêu: người chưa từng học code đọc comment vẫn hiểu file và từng hàm làm gì. Ngắn gọn.

## Cách viết cho dễ hiểu

- Dùng lời nói hằng ngày, mỗi câu một ý.
- Nói việc xảy ra ngoài đời, không đọc lại code. Viết "tìm tài khoản theo tên", không viết "truy vấn user theo username".
- Tránh thuật ngữ. Bắt buộc phải dùng thì giải thích ngay trong ngoặc.

| Thay vì | Viết |
|---|---|
| trả về | đưa ra kết quả |
| tham số | thông tin đưa vào |
| khởi tạo | chuẩn bị, tạo mới |
| truy vấn | tìm trong dữ liệu |
| validate | kiểm tra có hợp lệ không |
| parse | đọc và tách thông tin |
| mã băm | bản xáo trộn, không đọc ngược lại được |

## Quy tắc

- Chỉ thêm hoặc sửa comment, không đổi code. Thấy lỗi thì báo, không tự sửa.
- Đọc code trước khi viết, kể cả file được gọi đến. Không đoán theo tên hàm.
- Viết tiếng Việt có dấu, lưu UTF-8. Nếu dự án đang comment bằng tiếng khác thì theo dự án.
- Đã có comment cũ thì sửa lại, không viết chồng thêm.
- Không comment từng dòng. Trong thân hàm chỉ ghi ở đoạn khó hiểu, và nói rõ vì sao làm vậy.
- Nhiều file thì làm lần lượt từng file, không bỏ sót hàm nào.

## Đầu mỗi file

- **Làm gì:** file này lo việc gì (1-2 câu).
- **Dùng đến:** các file trong dự án mà nó gọi, mỗi file kèm vài chữ nói nhờ làm gì. Bỏ qua thư viện chuẩn và thư viện ngoài.

## Trên mỗi hàm

- **Làm gì:** 1 câu.
- **Cách làm:** 2-4 bước chính, theo thứ tự chạy.
- **Dùng đến:** đường dẫn file (nhờ làm gì). Không gọi file khác thì bỏ dòng này.

Hàm quá đơn giản (1-2 dòng) chỉ cần một câu nói nó làm gì.
Đường dẫn file tính từ thư mục gốc của dự án.

## Cú pháp theo ngôn ngữ

| Ngôn ngữ | Đầu file | Trên hàm |
|---|---|---|
| Rust | `//!` | `///` |
| C# | `//` | `/// <summary>` và `/// <remarks>` |
| C, C++, JS, TS, Java | `/** */` | `/** */` |
| PHP | `/** */` ngay sau `<?php` | `/** */` |
| Python | docstring đầu file | docstring trong hàm |
| SQL | `--` | `--` |

Với C#, trong comment XML phải viết `<` là `&lt;` và `&` là `&amp;`.

## Ví dụ (Rust)

```rust
//! Làm gì: cho người dùng đăng nhập.
//! Dùng đến:
//! - db/user_repo.rs: tìm tài khoản trong dữ liệu.
//! - auth/password.rs: xem mật khẩu có đúng không.

/// Làm gì: quyết định người này có được vào hay không.
/// Cách làm:
/// 1. Tìm tài khoản theo tên. Không thấy thì từ chối.
/// 2. So mật khẩu vừa gõ với mật khẩu đã lưu (lưu dạng xáo trộn để không ai đọc được).
/// 3. Khớp thì cho vào, không khớp thì từ chối.
/// Dùng đến: db/user_repo.rs (tìm tài khoản), auth/password.rs (so mật khẩu).
pub fn login(name: &str, pass: &str) -> Result<User, AuthError> {
```

## Kiểm tra trước khi trả kết quả

1. Đọc lại như người không biết code: còn chữ nào khó hiểu thì viết lại.
2. So với bản gốc: chỉ có comment thay đổi.
3. Biên dịch hoặc chạy thử nếu làm được.
4. Báo ngắn: đã comment file nào, chỗ nào chưa chắc hoặc nghi có lỗi.
