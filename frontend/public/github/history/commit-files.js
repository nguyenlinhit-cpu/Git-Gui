'use strict';

/**
 * ============================================================================
 * CHỨC NĂNG CỦA FILE (history/commit-files.js)
 * ============================================================================
 * - Xử lý toàn bộ phần xem thay đổi tệp (diff) bên trong màn hình chi tiết một
 *   commit GitHub: phân tích patch diff, vẽ từng tệp ở chế độ hai cột (split)
 *   hoặc một cột (unified), thu gọn các tệp diff lớn để tránh lag, dựng cây
 *   thư mục tệp bên trái, lọc tệp theo tên/trạng thái và tìm kiếm mã nguồn
 *   trong các patch đã tải (kèm nhảy tới từng dòng khớp trước/sau).
 * - Hình dung đơn giản: Giống khu vực "Files changed" của GitHub — bên trái là
 *   cây thư mục các tệp thay đổi, bên phải là danh sách diff chi tiết có nút
 *   sao chép đường dẫn, chuyển chế độ diff, mở xem toàn bộ tệp và ô tìm kiếm
 *   từng dòng code bị sửa.
 *
 * LIÊN KẾT / GỌI ĐẾN ĐÂU:
 * - Được gọi từ `history/commit-detail.js`: `appendGitHubCommitFile()` và
 *   `applyGitHubCommitFileFilters()`.
 * - Gọi lại `history/commit-detail.js`: `updateGitHubCommitSummary()`,
 *   `browseGitHubCommitFiles()`.
 * - Gọi hàm dùng chung: `renderFileDiff()` (vẽ bảng diff hai cột),
 *   `buildFileTree()`, `createTreeItem()`, `fileIconCode()`, `branchSearchText()`
 *   (từ `branch-picker.js`), `copyGitHubHistoryText()` (từ `read-history.js`).
 *
 * CÁCH HOẠT ĐỘNG TỔNG QUAN:
 * 1. Mỗi tệp tải về được `appendGitHubCommitFile()` tạo khung; tệp lớn (>60KB
 *    hoặc >400 dòng) hoặc nằm sau tệp thứ 20 sẽ hiện nút "Load diff" để tránh
 *    treo giao diện.
 * 2. `renderGitHubCommitFile()` phân tích patch qua `parseGitHubCommitPatch()`
 *    rồi vẽ diff unified hoặc diff hai cột kèm các nút thao tác ở thanh tiêu đề.
 * 3. `renderGitHubCommitTree()` dựng cây thư mục có thể đóng/mở và bấm nhảy tới
 *    từng tệp (`focusGitHubCommitFile`).
 * 4. `searchGitHubCommitCode()` duyệt các dòng trong patch đang hiển thị, gom
 *    danh sách khớp và tô sáng từng dòng khớp qua `showGitHubCommitSearchMatch()`.
 * ============================================================================
 */

/**
 * Chức năng: Phân tích chuỗi unified diff (`patch`) của một tệp do GitHub trả về thành danh sách các khối thay đổi (`hunks`) và từng dòng kèm số dòng bên cũ/bên mới.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `patch` (chuỗi văn bản unified diff bắt đầu bằng các dòng `@@ -old,+new @@`).
 *   - Đầu ra: Đối tượng `{ hunks, lines }` trong đó mỗi `line` gồm `{ raw, text, side: 'old' | 'new', number }`.
 * Gọi đến đâu: Chỉ dùng biểu thức chính quy và mảng thuần JavaScript.
 * Cách hoạt động:
 *   - Bước 1: Duyệt từng dòng của `patch`; nếu gặp dòng đầu khối `@@ -X,... +Y,... @@`, cập nhật bộ đếm `oldLine`, `newLine` và lưu vào `hunks`.
 *   - Bước 2: Bỏ qua các dòng trước hunk đầu tiên; với dòng `-` ghi nhận bên `old` và tăng `oldLine`, dòng `+` ghi nhận bên `new` và tăng `newLine`, dòng khoảng trắng `' '` (ngữ cảnh) tăng cả hai bộ đếm.
 */
function parseGitHubCommitPatch(patch) {
    const hunks=[];const lines=[];let oldLine=null;let newLine=null;
    for(const raw of patch.split('\n')) {
        // Khớp tiêu đề hunk chuẩn unified diff để biết số dòng bắt đầu ở phiên bản cũ và mới.
        const header=raw.match(/^@@ -(\d+)(?:,\d+)? \+(\d+)(?:,\d+)? @@/);
        if(header){oldLine=Number(header[1]);newLine=Number(header[2]);hunks.push({oldStart:oldLine,newStart:newLine});continue;}
        if(oldLine===null)continue;
        if(raw[0]==='-')lines.push({raw,text:raw.slice(1),side:'old',number:oldLine++});
        else if(raw[0]==='+')lines.push({raw,text:raw.slice(1),side:'new',number:newLine++});
        else if(raw[0]===' '){lines.push({raw,text:raw.slice(1),side:'new',number:newLine++});oldLine++;}
    }
    return {hunks,lines};
}

/**
 * Chức năng: Trang trí thanh tiêu đề (`<summary>`) của mỗi khung tệp diff với số dòng `+thêm`/`−xóa` tô màu và 3 nút nhanh (chép đường dẫn, chuyển kiểu diff split/unified, mở xem tệp tại commit).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `record` (bản ghi tệp trong `detail.fileMap`), `summary` (phần tử `<summary>` của khung tệp).
 *   - Đầu ra: Cập nhật vùng đếm dòng và gắn nhóm nút `.gh-commit-file-actions` vào `summary`.
 * Gọi đến đâu: Gọi `copyGitHubHistoryText()`, `renderGitHubCommitFile()`, `showGitHubCommitSearchMatch()`, `browseGitHubCommitFiles()`.
 * Cách hoạt động:
 *   - Bước 1: Thay phần `.muted` thành 2 thẻ `<span>` màu xanh (`+additions`) và đỏ (`−deletions`).
 *   - Bước 2: Tạo 3 nút biểu tượng; tự khóa nút đổi chế độ diff nếu GitHub không có patch, và khóa nút mở tệp nếu tệp đã bị xóa nhưng không có commit cha.
 *   - Bước 3: Chặn nổi bọt (`preventDefault` + `stopPropagation`) để bấm nút trên `<summary>` không làm đóng/mở khung `<details>` ngoài ý muốn.
 */
function commitFileHeader(record,summary) {
    const file=record.file;
    const counts=summary.querySelector('.muted');
    if(counts){const added=document.createElement('span');added.className='gh-commit-additions';added.textContent='+'+file.additions;const removed=document.createElement('span');removed.className='gh-commit-deletions';removed.textContent='−'+file.deletions;counts.replaceChildren(added,' ',removed);}
    const actions=document.createElement('span');actions.className='gh-commit-file-actions';
    for(const [label,text,handler] of [['Chép đường dẫn tệp','⧉',()=>copyGitHubHistoryText(file.path,$('gh-history-detail-copy-status'),$('gh-history-detail-error'))],['Đổi giữa diff hai cột và unified','‹›',()=>{
        record.unified=!record.unified;renderGitHubCommitFile(record);const detail=ghHistoryContext?.detail;if(detail?.matches[detail.matchIndex]?.record===record)showGitHubCommitSearchMatch();
    }],['Xem tệp tại commit này','▧',()=>browseGitHubCommitFiles(file.path)]]) {
        const button=document.createElement('button');button.type='button';button.className='gh-history-icon-button';button.title=label;button.setAttribute('aria-label',label);button.textContent=text;
        if(text==='‹›'){button.disabled=file.patch===null;button.setAttribute('aria-pressed',String(!record.unified));}
        if(text==='▧'&&file.status==='removed'&&!ghHistoryContext?.detail?.parents?.length){button.disabled=true;button.title='Không có parent để đọc tệp đã xóa.';}
        button.addEventListener('click',event=>{event.preventDefault();event.stopPropagation();return handler();});actions.appendChild(button);
    }
    summary.appendChild(actions);
}

/**
 * Chức năng: Vẽ hoàn chỉnh nội dung diff cho một tệp (`record`) theo chế độ đang chọn (unified một cột hoặc split hai cột qua `renderFileDiff`).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `record` (bản ghi tệp trong `detail.fileMap`).
 *   - Đầu ra: Thay thế nội dung bên trong `record.container`, đánh dấu `record.rendered = true` và cập nhật lại tóm tắt commit.
 * Gọi đến đâu: Gọi `parseGitHubCommitPatch()`, `renderFileDiff()`, `commitFileHeader()`, `updateGitHubCommitSummary()`.
 * Cách hoạt động:
 *   - Bước 1: Phân tích patch nếu chưa phân tích (`record.parsed`), giữ nguyên trạng thái đang mở/đóng (`wasOpen`).
 *   - Bước 2: Nếu đang chọn chế độ `unified` và có patch, dựng `<pre class="gh-commit-unified">` với từng dòng gắn `data-side` và `data-line` (để tìm kiếm code có thể nhảy tới chính xác).
 *   - Bước 3: Ngược lại, gọi `renderFileDiff()` để dựng bảng diff hai cột (hoặc hiện thông báo tệp nhị phân/tệp lớn không có patch).
 *   - Bước 4: Gắn thanh hành động bằng `commitFileHeader()`, đưa vào DOM và cập nhật thống kê commit.
 */
function renderGitHubCommitFile(record) {
    const file=record.file;const patch=file.patch||'';
    if(!record.parsed)record.parsed=parseGitHubCommitPatch(patch);
    const wasOpen=record.panel?.open!==false;
    let panel;
    if(record.unified&&file.patch!==null) {
        panel=document.createElement('details');panel.className='diff-file';
        const summary=document.createElement('summary');const name=document.createElement('strong');name.textContent=file.path;const counts=document.createElement('span');counts.className='muted';summary.append(name,counts);panel.appendChild(summary);
        const code=document.createElement('pre');code.className='gh-commit-unified';
        for(const line of record.parsed.lines){const span=document.createElement('span');span.className='gh-commit-unified-line '+(line.raw[0]==='+'?'added':line.raw[0]==='-'?'removed':'');span.dataset.side=line.side;span.dataset.line=String(line.number);span.textContent=line.raw;code.appendChild(span);}
        panel.appendChild(code);
    } else panel=renderFileDiff({...file,hunks:record.parsed.hunks},file.patch===null?'GitHub không cung cấp patch cho tệp nhị phân/tệp lớn này.':patch,null);
    panel.open=wasOpen;record.panel=panel;record.rendered=true;
    commitFileHeader(record,panel.querySelector('summary'));record.container.replaceChildren(panel);updateGitHubCommitSummary();
}

/**
 * Chức năng: Thêm một tệp thay đổi vào danh sách diff của commit; tự động trì hoãn vẽ (hiện nút "Load diff") với các tệp diff quá lớn hoặc từ tệp thứ 21 trở đi để giữ giao diện mượt mà.
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `detail` (`ghHistoryContext.detail`), `file` (dữ liệu một tệp thay đổi từ API `/api/github/commit`).
 *   - Đầu ra: Lưu bản ghi mới vào `detail.fileMap` và gắn khung tệp vào `#gh-history-detail-files`.
 * Gọi đến đâu: Gọi `commitFileHeader()` và `renderGitHubCommitFile()`.
 * Cách hoạt động:
 *   - Bước 1: Bỏ qua nếu `file.path` đã tồn tại trong `detail.fileMap`.
 *   - Bước 2: Tạo `container` và `record`, đưa vào `fileMap` và DOM.
 *   - Bước 3: Kiểm tra nếu patch lớn (> 60.000 ký tự hoặc > 400 dòng) hoặc tổng số tệp đã vượt 20 -> chỉ vẽ khung rút gọn kèm nút "Load diff"; ngược lại gọi `renderGitHubCommitFile()` vẽ ngay.
 */
function appendGitHubCommitFile(detail,file) {
    if(detail.fileMap.has(file.path))return;
    const container=document.createElement('div');container.className='gh-commit-file-container';container.dataset.path=file.path;
    const record={file,container,panel:null,rendered:false,unified:false};detail.fileMap.set(file.path,record);$('gh-history-detail-files').appendChild(container);
    // Ngưỡng trì hoãn vẽ: patch quá dài (>60KB hoặc >400 dòng) hoặc quá 20 tệp để tránh đơ trình duyệt.
    const large=file.patch!==null&&(file.patch.length>60000||(file.patch.match(/\n/g)||[]).length>400);
    if(file.patch!==null&&(large||detail.fileMap.size>20)) {
        const panel=document.createElement('details');panel.className='diff-file';panel.open=true;
        const summary=document.createElement('summary');const name=document.createElement('strong');name.textContent=file.path;const counts=document.createElement('span');counts.className='muted';summary.append(name,counts);commitFileHeader(record,summary);
        const button=document.createElement('button');button.type='button';button.className='btn gh-commit-load-diff';button.textContent='Load diff';button.addEventListener('click',()=>renderGitHubCommitFile(record));panel.append(summary,button);container.appendChild(panel);record.panel=panel;
    } else renderGitHubCommitFile(record);
}

/**
 * Chức năng: Trả về danh sách các bản ghi tệp đang khớp với cả bộ lọc từ khóa đường dẫn lẫn bộ lọc trạng thái tệp (added / modified / removed / renamed).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: Không có tham số (đọc `#gh-history-detail-filter`, `#gh-history-detail-file-state` và `ghHistoryContext.detail`).
 *   - Đầu ra: Mảng các `record` hợp lệ để hiển thị.
 * Gọi đến đâu: Gọi `branchSearchText()` (từ `branch-picker.js`).
 * Cách hoạt động:
 *   - Bước 1: Đọc từ khóa lọc (chuẩn hóa không dấu) và trạng thái tệp đang chọn.
 *   - Bước 2: Lọc `detail.fileMap.values()` theo `file.status` và kiểm tra `file.path` cùng `file.oldPath` (tên cũ nếu bị đổi tên) có chứa từ khóa không.
 */
function visibleGitHubCommitFiles() {
    const detail=ghHistoryContext?.detail;if(!detail)return [];
    const query=branchSearchText($('gh-history-detail-filter').value.trim());const state=$('gh-history-detail-file-state').value;
    return [...detail.fileMap.values()].filter(record=>(!state||record.file.status===state)&&(!query||branchSearchText(record.file.path+' '+(record.file.oldPath||'')).includes(query)));
}

/**
 * Chức năng: Vẽ cây thư mục tệp thay đổi ở thanh bên trái (`#gh-history-detail-tree`), hỗ trợ đóng/mở từng thư mục, biểu tượng tệp, huy hiệu trạng thái (+/−/R/M) và tự động bung thư mục khi gõ lọc.
 * Đầu vào / Đầu ra: Không nhận tham số; dựng lại toàn bộ DOM bên trong `#gh-history-detail-tree` và ẩn/hiện dòng rỗng.
 * Gọi đến đâu: Gọi `visibleGitHubCommitFiles()`, `buildFileTree()`, `createTreeItem()`, `fileIconCode()`, `focusGitHubCommitFile()`.
 * Cách hoạt động:
 *   - Bước 1: Lấy danh sách tệp đang hiển thị và dựng cấu trúc cây phân cấp bằng `buildFileTree()`.
 *   - Bước 2: Dùng hàm đệ quy nội bộ `render(node, depth)` để sắp xếp tệp và thư mục theo bảng chữ cái tiếng Việt, gắn huy hiệu trạng thái cho tệp và nút đóng/mở cho thư mục.
 *   - Bước 3: Tự mở các thư mục mới phát hiện hoặc khi từ khóa lọc vừa thay đổi để người dùng nhìn thấy ngay kết quả khớp.
 */
function renderGitHubCommitTree() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    const files=visibleGitHubCommitFiles();const tree=buildFileTree(files.map(record=>record.file.path));const query=$('gh-history-detail-filter').value.trim();const changedQuery=detail.treeQuery!==query;detail.treeQuery=query;
    // Hàm đệ quy dựng danh sách <ul> cho một nút thư mục ở độ sâu `depth`.
    function render(node,depth) {
        const list=document.createElement('ul');
        for(const file of [...node.files].sort((a,b)=>a.name.localeCompare(b.name,'vi'))) {
            const record=detail.fileMap.get(file.path);
            const {li,btn}=createTreeItem(8+depth*14,fileIconCode(file.path),file.name,{selected:detail.selectedPath===file.path,badge:{added:['+','gh-commit-additions'],removed:['−','gh-commit-deletions'],renamed:['R','muted'],modified:['M','muted']}[record.file.status]});
            btn.title=file.path+' · '+record.file.status;btn.setAttribute('aria-current',String(detail.selectedPath===file.path));btn.dataset.path=file.path;btn.addEventListener('click',()=>focusGitHubCommitFile(record));list.appendChild(li);
        }
        for(const [name,child] of [...node.dirs.entries()].sort((a,b)=>a[0].localeCompare(b[0],'vi'))) {
            if(!detail.knownDirs.has(child.path)||(query&&changedQuery)){detail.knownDirs.add(child.path);detail.expandedDirs.add(child.path);}
            const open=detail.expandedDirs.has(child.path);
            const {li,btn}=createTreeItem(8+depth*14,open?'default_folder_opened.svg':'default_folder.svg',name,{arrow:open?'▾':'▸'});
            btn.setAttribute('aria-expanded',String(open));btn.addEventListener('click',()=>{if(detail.expandedDirs.has(child.path))detail.expandedDirs.delete(child.path);else detail.expandedDirs.add(child.path);renderGitHubCommitTree();});list.appendChild(li);
            if(open)li.appendChild(render(child,depth+1));
        }
        return list;
    }
    const contents=render(tree,0);$('gh-history-detail-tree').replaceChildren(...contents.children);$('gh-history-detail-tree-empty').hidden=Boolean(files.length);
}

/**
 * Chức năng: Chọn và mở rộng một tệp diff cụ thể (tự nạp diff nếu trước đó đang bị thu gọn, bung mọi thư mục cha trên cây và tùy chọn cuộn màn hình tới đúng tệp đó).
 * Đầu vào / Đầu ra:
 *   - Đầu vào: `record` (bản ghi tệp cần chọn), `scroll` (boolean, mặc định `true` để cuộn tới đầu khung diff).
 *   - Đầu ra: Cập nhật `detail.selectedPath`, vẽ lại cây tệp và cuộn/focus tới tệp.
 * Gọi đến đâu: Gọi `renderGitHubCommitFile()` và `renderGitHubCommitTree()`.
 * Cách hoạt động:
 *   - Bước 1: Nếu tệp chưa được vẽ diff (`!record.rendered`), gọi `renderGitHubCommitFile(record)` ngay.
 *   - Bước 2: Đánh dấu mở tất cả thư mục cha trong `detail.expandedDirs`, lưu `selectedPath`, mở `<details>` và vẽ lại cây.
 *   - Bước 3: Nếu `scroll = true`, focus vào thanh `<summary>` và cuộn khung diff lên đầu vùng nhìn.
 */
function focusGitHubCommitFile(record,scroll=true) {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    if(!record.rendered)renderGitHubCommitFile(record);
    const parts=record.file.path.split('/');for(let index=1;index<parts.length;index++)detail.expandedDirs.add(parts.slice(0,index).join('/'));
    detail.selectedPath=record.file.path;record.panel.open=true;renderGitHubCommitTree();
    if(scroll){record.panel.querySelector('summary').focus({preventScroll:true});record.container.scrollIntoView({block:'start'});}
}

/**
 * Chức năng: Áp dụng bộ lọc tệp hiện tại: ẩn/hiện từng khung diff bên phải, vẽ lại cây tệp bên trái, cập nhật dòng thống kê số tệp khớp và chạy lại tìm kiếm mã nguồn (nếu đang có từ khóa tìm code).
 * Đầu vào / Đầu ra: Không nhận tham số; cập nhật `hidden` trên từng `record.container`, cây tệp và `#gh-history-detail-filter-status`.
 * Gọi đến đâu: Gọi `visibleGitHubCommitFiles()`, `renderGitHubCommitTree()`, `searchGitHubCommitCode()`.
 * Cách hoạt động:
 *   - Bước 1: Tạo tập `Set` các đường dẫn tệp thỏa mãn bộ lọc và bật/tắt `container.hidden` tương ứng.
 *   - Bước 2: Vẽ lại cây thư mục, hiện số tệp khớp bộ lọc và chạy lại tìm code nếu ô tìm code không rỗng.
 */
function applyGitHubCommitFileFilters() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    const visible=new Set(visibleGitHubCommitFiles().map(record=>record.file.path));
    for(const record of detail.fileMap.values())record.container.hidden=!visible.has(record.file.path);
    renderGitHubCommitTree();
    const filtered=$('gh-history-detail-filter').value.trim()||$('gh-history-detail-file-state').value;
    $('gh-history-detail-filter-status').textContent=filtered?visible.size+' / '+detail.fileMap.size+' loaded files match.':'';
    if($('gh-history-detail-search').value.trim())searchGitHubCommitCode();
}

/**
 * Chức năng: Xóa toàn bộ kết quả và tô sáng của lần tìm kiếm mã nguồn trước đó trong commit.
 * Đầu vào / Đầu ra: Không có tham số; đặt lại `detail.matches`, gỡ lớp `.gh-commit-code-match` và khóa hai nút Trước/Sau.
 * Gọi đến đâu: Thao tác DOM qua `$()`.
 * Cách hoạt động:
 *   - Bước 1: Đặt mảng `matches` rỗng và `matchIndex = -1`.
 *   - Bước 2: Gỡ tô sáng trên mọi dòng code cũ, xóa dòng trạng thái tìm kiếm và khóa nút nhảy Trước/Sau.
 */
function clearGitHubCommitSearch() {
    const detail=ghHistoryContext?.detail;
    if(detail){detail.matches=[];detail.matchIndex=-1;}
    for(const code of $('gh-history-detail-files').querySelectorAll('.gh-commit-code-match'))code.classList.remove('gh-commit-code-match');
    $('gh-history-detail-search-status').textContent='';$('gh-history-detail-search-prev').disabled=true;$('gh-history-detail-search-next').disabled=true;
}

/**
 * Chức năng: Tìm kiếm chuỗi mã nguồn bên trong các dòng patch của những tệp đang hiển thị (có tùy chọn phân biệt chữ HOA/thường `Match case`) và nhảy tới kết quả đầu tiên.
 * Đầu vào / Đầu ra: Không nhận tham số; điền `detail.matches`, bật/tắt nút Trước/Sau và gọi `showGitHubCommitSearchMatch()`.
 * Gọi đến đâu: Gọi `clearGitHubCommitSearch()`, `visibleGitHubCommitFiles()`, `parseGitHubCommitPatch()`, `showGitHubCommitSearchMatch()`.
 * Cách hoạt động:
 *   - Bước 1: Xóa kết quả cũ và đọc từ khóa ở `#gh-history-detail-search`; nếu trống thì dừng.
 *   - Bước 2: Duyệt qua các tệp đang hiển thị có patch; phân tích patch nếu chưa có và thu thập mọi dòng khớp từ khóa vào `detail.matches`.
 *   - Bước 3: Nếu không tìm thấy thì báo "No matches in loaded patches."; ngược lại chọn kết quả đầu tiên (`matchIndex = 0`) và gọi `showGitHubCommitSearchMatch()`.
 */
function searchGitHubCommitCode() {
    const detail=ghHistoryContext?.detail;if(!detail)return;
    clearGitHubCommitSearch();let query=$('gh-history-detail-search').value;if(!query)return;
    const matchCase=$('gh-history-detail-match-case').checked;if(!matchCase)query=query.toLocaleLowerCase();
    for(const record of visibleGitHubCommitFiles()) {
        if(record.file.patch===null)continue;
        if(!record.parsed)record.parsed=parseGitHubCommitPatch(record.file.patch);
        for(const line of record.parsed.lines)if((matchCase?line.text:line.text.toLocaleLowerCase()).includes(query))detail.matches.push({record,line});
    }
    const found=detail.matches.length;$('gh-history-detail-search-prev').disabled=!found;$('gh-history-detail-search-next').disabled=!found;
    if(!found){$('gh-history-detail-search-status').textContent='No matches in loaded patches.';return;}
    detail.matchIndex=0;showGitHubCommitSearchMatch();
}

/**
 * Chức năng: Tô sáng và cuộn màn hình đến đúng dòng mã nguồn tương ứng với kết quả tìm kiếm hiện tại (`detail.matchIndex`).
 * Đầu vào / Đầu ra: Không nhận tham số; tự động bung tệp diff chứa dòng khớp, tô sáng dòng khớp và cập nhật bộ đếm `X / Y matching lines`.
 * Gọi đến đâu: Gọi `focusGitHubCommitFile()` và dùng `querySelector` + `scrollIntoView()`.
 * Cách hoạt động:
 *   - Bước 1: Gỡ lớp tô sáng cũ và gọi `focusGitHubCommitFile(match.record, false)` để bảo đảm khung diff của tệp đó đã được vẽ và mở ra.
 *   - Bước 2: Tìm đúng phần tử dòng theo `[data-side][data-line]` (ở chế độ 2 cột, nội dung code là ô kế tiếp `nextElementSibling` của ô số dòng).
 *   - Bước 3: Gắn lớp `.gh-commit-code-match`, cuộn dòng đó vào giữa màn hình và cập nhật dòng trạng thái `X / Y`.
 */
function showGitHubCommitSearchMatch() {
    const detail=ghHistoryContext?.detail;const match=detail?.matches[detail.matchIndex];if(!match)return;
    for(const code of $('gh-history-detail-files').querySelectorAll('.gh-commit-code-match'))code.classList.remove('gh-commit-code-match');
    focusGitHubCommitFile(match.record,false);
    const selector='[data-side="'+match.line.side+'"][data-line="'+match.line.number+'"]';
    const target=match.record.panel.querySelector(selector);
    // Ở chế độ diff 2 cột, `target` là ô số dòng nên nội dung mã nằm ở ô kế bên (`nextElementSibling`).
    const code=match.record.unified?target:target?.nextElementSibling;
    if(code){code.classList.add('gh-commit-code-match');code.scrollIntoView({block:'center'});}else match.record.container.scrollIntoView({block:'start'});
    $('gh-history-detail-search-status').textContent=(detail.matchIndex+1)+' / '+detail.matches.length+' matching lines in loaded patches.';
}

// Lọc tệp ngay khi gõ đường dẫn hoặc đổi trạng thái (Added/Modified/Removed/Renamed).
$('gh-history-detail-filter').addEventListener('input',applyGitHubCommitFileFilters);
$('gh-history-detail-file-state').addEventListener('change',applyGitHubCommitFileFilters);
// Nút ẩn/hiện thanh cây tệp bên trái để nhường toàn bộ chiều ngang cho vùng xem diff.
$('gh-history-detail-toggle-tree').addEventListener('click',()=>{
    const hidden=!$('gh-history-detail-sidebar').hidden;$('gh-history-detail-sidebar').hidden=hidden;$('gh-history-detail-toggle-tree').setAttribute('aria-expanded',String(!hidden));
    $('gh-history-detail-layout').classList[hidden?'add':'remove']('gh-commit-tree-hidden');
});
// Gửi form tìm code (nhấn Enter): chạy tìm kiếm trên các patch đã tải.
$('gh-history-detail-search-form').addEventListener('submit',event=>{event.preventDefault();searchGitHubCommitCode();});
// Khi đang gõ lại từ khóa mới: xóa kết quả cũ và nhắc nhấn Enter để bắt đầu tìm (tránh tìm liên tục gây chậm với commit lớn).
$('gh-history-detail-search').addEventListener('input',()=>{clearGitHubCommitSearch();if($('gh-history-detail-search').value)$('gh-history-detail-search-status').textContent='Press Enter to search loaded patches.';});
// Hai nút Trước (-1) / Sau (+1): di chuyển vòng tròn qua các dòng mã nguồn khớp tìm kiếm.
for(const [id,direction] of [['gh-history-detail-search-prev',-1],['gh-history-detail-search-next',1]])$(id).addEventListener('click',()=>{
    const detail=ghHistoryContext?.detail;if(!detail?.matches.length)return;detail.matchIndex=(detail.matchIndex+direction+detail.matches.length)%detail.matches.length;showGitHubCommitSearchMatch();
});
// Tích/bỏ tích "Match case": chạy lại tìm kiếm ngay với tùy chọn mới.
$('gh-history-detail-match-case').addEventListener('change',searchGitHubCommitCode);
// Tích/bỏ tích "Wrap lines": bật hoặc tắt xuống dòng tự động trong vùng mã diff.
$('gh-history-detail-wrap').addEventListener('change',()=>{$('gh-history-detail-files').classList[$('gh-history-detail-wrap').checked?'remove':'add']('gh-commit-nowrap');});
