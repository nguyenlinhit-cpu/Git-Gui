// Frontend chỉ lo giao diện: gọi API backend rồi hiển thị.
// Dùng textContent nên đầu ra luôn được escape.
(async () => {
    const info = document.getElementById('info');
    const error = document.getElementById('error');
    try {
        const res = await fetch('/api/check');
        const data = await res.json();
        if (!data.ok) throw new Error(data.error);

        const rows = {
            'Đường dẫn git': data.gitPath,
            'Phiên bản': data.version,
            'Thư mục hiện tại': data.cwd,
            'Là repo git?': data.isRepository ? 'Có' : 'Không',
        };
        for (const [label, value] of Object.entries(rows)) {
            const tr = info.insertRow();
            const th = document.createElement('th');
            th.align = 'left';
            th.textContent = label;
            tr.appendChild(th);
            tr.insertCell().textContent = value;
        }
        info.hidden = false;
    } catch (e) {
        error.textContent = e.message;
        error.hidden = false;
    }
})();
