const diff_view = @import("diff.zig");
const icons = @import("icons.zig");
const github = @import("github.zig");
const profile = @import("profile.zig");
const std = @import("std");
const g = @import("gtk.zig");
const Api = @import("../backend/git/api.zig");
const host = @import("../backend/system/host.zig");
const command = @import("../backend/git/command.zig");
const p = @import("../backend/git/parse.zig");
const j = @import("../common.zig");
const S = []const u8;
const W = g.W;
const text = diff_view.text;
const Z = g.Z;
const Action = enum(usize) { explorer, git, github_profile, config, theme, open, refresh, init, clone, fetch, pull, push, github_account, save, stage, stage_all, commit, code, blame, worktree, staged, history, more, inspect, compare, restore_file, restore_repo };
var base: Api = undefined;
var window: W = undefined;
var path: W = undefined;
var info: W = undefined;
var status: W = undefined;
var view: W = undefined;
var name: W = undefined;
var email: W = undefined;
var message: W = undefined;

var first: W = undefined;
var last: W = undefined;
var rev_a: W = undefined;
var rev_b: W = undefined;
var repo_area: W = undefined;
var profile_area: W = undefined;
var remote_actions: W = undefined;
var repo_open = false;
var section: usize = 0;
var init_button: W = undefined;
var clone_button: W = undefined;
var loaded: usize = 0;
var smoke_ok = false;
fn pack(parent: W, item: W, grow: bool) W {
    g.gtk_box_pack_start(parent, item, @intFromBool(grow), 1, 0);
    return item;
}
fn row(parent: W) W {
    return pack(parent, g.gtk_box_new(0, 6), false);
}
fn label(parent: W, title: Z, grow: bool) W {
    const w = pack(parent, g.gtk_label_new(title), grow);
    g.gtk_label_set_xalign(w, 0);
    if (grow) g.gtk_label_set_ellipsize(w, 3);
    return w;
}
fn button(parent: W, title: Z, action: Action) W {
    const w = pack(parent, g.gtk_button_new_with_label(title), false);
    _ = g.g_signal_connect_data(w, "clicked", @ptrCast(&clicked), @backingInt(action), null, 0);
    return w;
}
fn entry(parent: W, title: Z, width: c_int) W {
    const w = pack(parent, g.gtk_entry_new(), width == 0);
    g.gtk_entry_set_placeholder_text(w, title);
    g.gtk_entry_set_width_chars(w, if (width == 0) 12 else width);
    return w;
}
var second: W = undefined;
var right_scroll: W = undefined;
var last_scroll: W = undefined;
var filter: W = undefined;
var placeholder: W = undefined;
var editor_panes: W = undefined;
var first_button: ?W = null;
fn pane(parent: W, width: c_int) W {
    const scroll = pack(parent, g.gtk_scrolled_window_new(null, null), width == 0);
    last_scroll = scroll;
    g.gtk_widget_set_size_request(scroll, width, 180);
    const w = g.gtk_text_view_new();
    g.gtk_text_view_set_editable(w, 0);
    g.gtk_text_view_set_monospace(w, 1);
    g.gtk_text_view_set_left_margin(w, 12);
    g.gtk_text_view_set_top_margin(w, 12);
    g.gtk_container_add(scroll, w);
    return g.gtk_text_view_get_buffer(w);
}
fn input(w: W) S {
    return std.mem.span(g.gtk_entry_get_text(w));
}
fn selected(w: W) S {
    return std.mem.span(g.gtk_combo_box_get_active_id(w) orelse return "");
}
var config: W = undefined;
var sidebar: W = undefined;
var git: W = undefined;
var tree: W = undefined;
var commits: W = undefined;
var revisions: W = undefined;
var range: W = undefined;
var filename: W = undefined;
var repo_title: W = undefined;
var theme_button: W = undefined;
var provider: W = undefined;
var tabs: [3]W = undefined;
var rail: [3]W = undefined;
var light = false;
var chosen_button: ?W = null;
fn named(w: W, id: Z) W {
    g.gtk_widget_set_name(w, id);
    return w;
}
fn style(w: W, id: Z, on: bool) void {
    const ctx = g.gtk_widget_get_style_context(w);
    if (on) g.gtk_style_context_add_class(ctx, id) else g.gtk_style_context_remove_class(ctx, id);
}
fn theme() void {
    const css = @embedFile("theme.css");
    const light_css = comptime "@define-color surface #f6f8fa; @define-color canvas #ffffff; @define-color fg #24292f; @define-color border #d0d7de; @define-color hover #eaeef2; @define-color muted #57606a; @define-color link #075ebc; " ++ css[std.mem.find(u8, css, "* {").?..] ++ "#tree button.new label {color:#19713c;} #tree button.changed label {color:#895800;}";
    _ = g.gtk_css_provider_load_from_data(provider, if (light) light_css else css, -1, null);
    g.gtk_button_set_label(theme_button, if (light) "☾  Dark" else "☀  Light");
}
fn list(parent: W, id: Z) W {
    const sc = pack(parent, g.gtk_scrolled_window_new(null, null), true);
    g.gtk_scrolled_window_set_policy(sc, 1, 1);
    const box = named(g.gtk_box_new(1, 0), id);
    g.gtk_container_add(sc, box);
    return box;
}
fn side(index: usize) void {
    section = index;
    g.gtk_widget_set_visible(repo_area, @intFromBool(repo_open and index != 2));
    g.gtk_widget_set_visible(profile_area, @intFromBool(index == 2));
    g.gtk_widget_set_visible(sidebar, @intFromBool(index == 0));
    g.gtk_widget_set_visible(git, @intFromBool(index == 1));
    for (rail, 0..) |w, i| style(w, "active", i == index);
}
fn reloadProfile() void {
    if (section == 2) profile.load();
}
var annotations = std.heap.ArenaAllocator.init(std.heap.page_allocator);
var notes: []const S = &.{};
var active_line: ?usize = null;
var scheduled = false;

fn cursorChanged(_: W, _: *anyopaque, _: usize) callconv(.c) void {
    if (notes.len == 0 or scheduled) return;
    scheduled = true;
    _ = g.g_idle_add(&updateNote, null);
}
fn lineEnd(index: usize) g.Iter {
    var it: g.Iter = undefined;
    g.gtk_text_buffer_get_iter_at_line(view, &it, @intCast(index));
    _ = g.gtk_text_iter_forward_to_line_end(&it);
    return it;
}
fn updateNote(_: ?*anyopaque) callconv(.c) c_int {
    defer scheduled = false;
    if (notes.len == 0) return 0;
    var cursor: g.Iter = undefined;
    g.gtk_text_buffer_get_iter_at_mark(view, &cursor, g.gtk_text_buffer_get_insert(view));
    const index: usize = @intCast(g.gtk_text_iter_get_line(&cursor));
    if (active_line == index) return 0;
    if (active_line) |prev| {
        var end = lineEnd(prev);
        var start = end;
        const count = std.unicode.utf8CountCodepoints(notes[prev]) catch return 0;
        _ = g.gtk_text_iter_backward_chars(&start, @intCast(count));
        g.gtk_text_buffer_delete(view, &start, &end);
    }
    active_line = null;
    if (index < notes.len) {
        active_line = index;
        const note = notes[index];
        var end = lineEnd(index);
        g.gtk_text_buffer_insert_with_tags_by_name(view, &end, note.ptr, @intCast(note.len), "annotation", @as(?Z, null));
    }
    return 0;
}
fn commitNote(a: std.mem.Allocator, line: j.Json) !S {
    const hash = j.str(line, "shortHash");
    if (p.eq(hash, "0000000")) return "    Bạn • Thay đổi chưa commit";
    const date = j.str(line, "authorDate");
    return std.fmt.allocPrint(a, "    {s} · {s} · {s}  •  {s}", .{ j.str(line, "author"), date[0..@min(10, date.len)], hash, j.str(line, "summary") });
}
fn annotate(api: *Api, file: S) !void {
    const result = call(api, "blame", .{ .file = file }, false) catch {
        g.gtk_label_set_text(info, try z(api, if (api.message.len > 0) api.message else "Chưa có thông tin commit."));
        return;
    };
    const lines = j.array(result, "lines");
    const a = annotations.allocator();
    const hints = try a.alloc(S, lines.len);
    for (lines, hints) |line, *hint| hint.* = try commitNote(a, line);
    notes = hints;
    var start: g.Iter = undefined;
    g.gtk_text_buffer_get_iter_at_line(view, &start, 0);
    g.gtk_text_buffer_place_cursor(view, &start);
    _ = updateNote(null);
}

fn tab(index: usize) void {
    notes = &.{};
    active_line = null;
    _ = annotations.reset(.free_all);
    text(view, "");
    g.gtk_widget_set_visible(placeholder, 0);
    g.gtk_widget_set_visible(editor_panes, 1);
    g.gtk_widget_set_visible(right_scroll, 0);
    for (tabs, 0..) |w, i| style(w, "active", i == index);
    g.gtk_widget_set_visible(range, @intFromBool(index == 1));
    g.gtk_widget_set_visible(revisions, @intFromBool(index == 2));
}
fn layout() void {
    window = g.gtk_window_new(0);
    g.gtk_window_set_title(window, "Git GUI");
    g.gtk_window_set_default_size(window, 1200, 760);
    _ = g.g_signal_connect_data(window, "destroy", @ptrCast(&quit), 0, null, 0);
    const root = g.gtk_box_new(1, 0);
    g.gtk_container_add(window, root);
    const top = named(row(root), "top");
    _ = named(pack(top, icons.image("github"), false), "logo");
    _ = named(label(top, "Git GUI", false), "brand");
    path = entry(top, "Đường dẫn thư mục", 0);
    _ = g.g_signal_connect_data(path, "activate", @ptrCast(&clicked), @backingInt(Action.refresh), null, 0);
    const pick = button(top, "Chọn thư mục…", .open);
    g.gtk_button_set_image(pick, icons.image("folder"));
    g.gtk_button_set_always_show_image(pick, 1);
    clone_button = button(top, "Clone…", .clone);
    _ = named(button(top, "Kiểm tra", .refresh), "check");
    _ = button(top, "⚙  Cấu hình Repo", .config);
    theme_button = button(top, "☀  Light", .theme);
    config = named(row(root), "config");
    name = entry(config, "Tên tác giả", 0);
    email = entry(config, "Email", 0);
    _ = button(config, "Lưu danh tính toàn cục", .save);
    init_button = button(root, "Khởi tạo repo (git init)", .init);
    const controls = pack(root, g.gtk_box_new(0, 0), true);
    const bar = named(pack(controls, g.gtk_box_new(1, 0), false), "rail");
    for ([_]Action{ .explorer, .git, .github_profile }, 0..) |action, i| {
        rail[i] = pack(bar, g.gtk_button_new(), false);
        g.gtk_container_add(rail[i], switch (action) {
            .explorer => icons.image("explorer"),
            .git => icons.image("branch"),
            .github_profile => named(icons.image("github"), "logo"),
            else => unreachable,
        });
        const title: Z = ([_]Z{ "Cây thư mục", "Commit & History", "GitHub" })[i];
        g.gtk_widget_set_tooltip_text(rail[i], title);
        g.g_object_set(g.gtk_widget_get_accessible(rail[i]), "accessible-name", title, @as(?Z, null));
        _ = g.g_signal_connect_data(rail[i], "clicked", @ptrCast(&clicked), @backingInt(action), null, 0);
    }
    _ = named(rail[2], "github-button");
    const account = g.gtk_button_new();
    g.gtk_container_add(account, icons.image("account"));
    const account_title: Z = "Tài khoản GitHub";
    g.gtk_widget_set_tooltip_text(account, account_title);
    g.g_object_set(g.gtk_widget_get_accessible(account), "accessible-name", account_title, @as(?Z, null));
    _ = g.g_signal_connect_data(account, "clicked", @ptrCast(&clicked), @backingInt(Action.github_account), null, 0);
    g.gtk_box_pack_end(bar, account, 0, 0, 0);
    profile_area = named(pack(controls, g.gtk_box_new(1, 0), true), "github-profile");
    const profile_bar = named(row(profile_area), "profile-toolbar");
    _ = named(label(profile_bar, "GitHub", true), "profile-title");
    _ = button(profile_bar, "Làm mới", .github_profile);
    _ = button(profile_bar, "Clone…", .clone);
    remote_actions = pack(profile_bar, g.gtk_box_new(0, 6), false);
    for ([_]Z{ "Fetch", "Pull", "Push" }, [_]Action{ .fetch, .pull, .push }) |title, action| {
        _ = button(remote_actions, title, action);
    }
    profile.view(profile_area);
    github.auth_changed = &reloadProfile;
    repo_area = pack(controls, g.gtk_box_new(0, 0), true);
    sidebar = named(pack(repo_area, g.gtk_box_new(1, 0), false), "sidebar");
    g.gtk_widget_set_size_request(sidebar, 256, -1);
    const heading = named(row(sidebar), "heading");
    _ = label(heading, "EXPLORER", false);
    repo_title = named(label(heading, "", true), "repo");
    tree = list(sidebar, "tree");
    git = named(pack(repo_area, g.gtk_box_new(1, 6), false), "git");
    g.gtk_widget_set_size_request(git, 280, -1);
    const history = row(git);
    _ = label(history, "Lịch sử", true);
    _ = button(history, "Làm mới", .history);
    _ = button(history, "Tải thêm", .more);
    commits = list(git, "history");
    status = pane(git, 0);
    const changes = row(git);
    _ = button(changes, "Chưa stage", .worktree);
    _ = button(changes, "Đã stage", .staged);
    _ = button(git, "Add tất cả", .stage_all);
    message = entry(git, "Nội dung commit…", 0);
    _ = named(button(git, "Commit", .commit), "commit");
    const editor = named(pack(repo_area, g.gtk_box_new(1, 0), true), "editor");
    const tools = named(pack(editor, g.gtk_box_new(0, 0), false), "toolbar");
    tabs = .{ button(tools, "Code & Blame", .code), button(tools, "Blame theo dòng", .blame), button(tools, "So sánh", .compare) };
    inline for (.{ "code", "blame", "diff" }, 0..) |key, i| {
        g.gtk_button_set_image(tabs[i], icons.image(key));
        g.gtk_button_set_always_show_image(tabs[i], 1);
    }
    filename = named(label(tools, "", true), "filename");
    _ = button(tools, "Stage tệp", .stage);
    range = named(row(editor), "options");
    first = entry(range, "Từ dòng", 8);
    last = entry(range, "Đến dòng", 8);
    _ = button(range, "Xem blame", .blame);
    revisions = named(row(editor), "options");
    _ = label(revisions, "A", false);
    rev_a = pack(revisions, g.gtk_combo_box_text_new(), true);
    _ = label(revisions, "B", false);
    rev_b = pack(revisions, g.gtk_combo_box_text_new(), true);
    filter = pack(revisions, g.gtk_toggle_button_new_with_label("Chỉ tệp này"), false);
    _ = g.g_signal_connect_data(filter, "clicked", @ptrCast(&clicked), @backingInt(Action.compare), null, 0);
    _ = button(revisions, "A → B", .compare);
    _ = button(revisions, "Khôi phục tệp", .restore_file);
    _ = named(button(revisions, "Khôi phục repo", .restore_repo), "restore");
    placeholder = named(pack(editor, g.gtk_box_new(1, 12), true), "placeholder");
    g.gtk_widget_set_valign(placeholder, 3);
    g.gtk_widget_set_halign(placeholder, 3);
    _ = pack(placeholder, icons.image("empty"), false);
    _ = named(pack(placeholder, g.gtk_label_new("Chưa mở tệp"), false), "empty-title");
    _ = pack(placeholder, g.gtk_label_new("Chọn tệp trong Explorer để xem mã nguồn và tác giả từng dòng."), false);
    const open_repo = pack(placeholder, g.gtk_box_new(0, 0), false);
    g.gtk_widget_set_halign(open_repo, 3);
    _ = button(open_repo, "Mở thư mục khác…", .open);
    const panes = pack(editor, g.gtk_box_new(0, 1), true);
    editor_panes = panes;
    g.gtk_box_set_homogeneous(panes, 1);
    view = pane(panes, 0);
    _ = g.gtk_text_buffer_create_tag(view, "annotation", "foreground", "#8299af", "style", @as(c_int, 2), @as(?Z, null));
    _ = g.gtk_text_buffer_create_tag(view, "syntax-keyword", "foreground", "#ff7b72", "weight", @as(c_int, 700), @as(?Z, null));
    _ = g.gtk_text_buffer_create_tag(view, "syntax-string", "foreground", "#a5d6ff", @as(?Z, null));
    _ = g.gtk_text_buffer_create_tag(view, "syntax-comment", "foreground", "#8b949e", "style", @as(c_int, 2), @as(?Z, null));
    _ = g.gtk_text_buffer_create_tag(view, "syntax-number", "foreground", "#79c0ff", @as(?Z, null));
    _ = g.g_signal_connect_data(view, "notify::cursor-position", @ptrCast(&cursorChanged), 0, null, 0);
    const scroll = g.gtk_scrolled_window_get_vadjustment(last_scroll);
    second = pane(panes, 0);
    right_scroll = last_scroll;
    g.gtk_scrolled_window_set_vadjustment(right_scroll, scroll);
    for ([_]W{ view, second }) |buffer| {
        for ([_]Z{ "minus", "plus", "header", "normal" }, [_]Z{ "#592c34", "#174832", "#273b50", "#252526" }) |tag, color| {
            if (p.eq(std.mem.span(tag), "normal")) {
                _ = g.gtk_text_buffer_create_tag(buffer, tag, "weight", @as(c_int, 400), @as(?Z, null));
            } else _ = g.gtk_text_buffer_create_tag(buffer, tag, "paragraph-background", color, "foreground", "#efefef", @as(?Z, null));
        }
    }
    info = named(label(row(root), "", true), "footer");
    provider = g.gtk_css_provider_new();
    theme();
    g.gtk_style_context_add_provider_for_screen(g.gdk_screen_get_default(), provider, 800);
    g.gtk_widget_show_all(window);
    g.gtk_widget_set_visible(config, 0);
    side(0);
    tab(0);
}
var tree_content: ?W = null;
var history_content: ?W = null;
fn reset(parent: W, slot: *?W) W {
    if (slot.*) |w| g.gtk_widget_destroy(w);
    slot.* = pack(parent, g.gtk_box_new(1, 0), false);
    return slot.*.?;
}
fn selectFile(w: W, _: usize) callconv(.c) void {
    const file = g.gtk_widget_get_tooltip_text(w) orelse return;
    defer g.g_free(@ptrCast(file));
    if (chosen_button) |prev| style(prev, "selected", false);
    chosen_button = w;
    style(w, "selected", true);
    g.gtk_label_set_text(filename, file);
    _ = perform(.code);
}
fn selectCommit(_: W, i: usize) callconv(.c) void {
    g.gtk_combo_box_set_active(rev_b, @intCast(i));
    _ = perform(.inspect);
}
fn treeLess(_: void, x: j.Json, y: j.Json) bool {
    var left = std.mem.splitScalar(u8, x.string, '/');
    var right = std.mem.splitScalar(u8, y.string, '/');
    while (left.next()) |a| {
        const b = right.next() orelse return false;
        const folder = left.peek() != null;
        if (folder != (right.peek() != null)) return folder;
        if (!p.eq(a, b)) return std.ascii.lessThanIgnoreCase(a, b);
    }
    return false;
}
fn buildTree(api: *Api, state: j.Json) !void {
    const paths = try api.a.dupe(j.Json, j.array(try call(api, "explorer", .{}, false), "files"));
    std.mem.sort(j.Json, paths, {}, treeLess);
    chosen_button = null;
    first_button = null;
    const root = reset(tree, &tree_content);
    var dirs: std.StringHashMapUnmanaged(W) = .empty;
    var marks: std.StringHashMapUnmanaged(Z) = .empty;
    for (j.array(state, "files")) |item| {
        const key = j.str(item, "path");
        const work = p.trim(j.str(item, "worktree"));
        const mark: Z = if (j.yes(item, "conflicted")) "!" else if (j.yes(item, "untracked")) "U" else try z(api, if (work.len > 0) work else j.str(item, "index"));
        try marks.put(api.a, key, mark);
        for (key, 0..) |ch, i| if (ch == '/') {
            try marks.put(api.a, key[0..i], "●");
        };
    }
    for (paths) |file| {
        const s = file.string;
        var parent = root;
        var start: usize = 0;
        for (s, 0..) |ch, i| if (ch == '/') {
            const res = try dirs.getOrPut(api.a, s[0..i]);
            if (!res.found_existing) {
                const exp = pack(parent, g.gtk_expander_new(""), false);
                const folder = g.gtk_box_new(0, 7);
                _ = pack(folder, icons.image("folder"), false);
                _ = label(folder, try z(api, s[start..i]), true);
                if (marks.get(s[0..i])) |dot| _ = named(label(folder, dot, false), "dot");
                g.gtk_expander_set_label_widget(exp, folder);
                g.gtk_widget_set_margin_start(exp, 8);
                const box = g.gtk_box_new(1, 0);
                g.gtk_widget_set_margin_start(box, 10);
                g.gtk_container_add(exp, box);
                res.value_ptr.* = box;
            }
            parent = res.value_ptr.*;
            start = i + 1;
        };
        const mark = marks.get(s);
        const w = pack(parent, g.gtk_button_new(), false);
        const line = g.gtk_box_new(0, 7);
        g.gtk_container_add(w, line);
        const icon = named(label(line, "", false), "file-icon");
        g.gtk_widget_set_size_request(icon, 24, -1);
        g.gtk_label_set_xalign(icon, 0.5);
        g.gtk_label_set_markup(icon, icons.file(s[start..]));
        _ = label(line, try z(api, s[start..]), true);
        if (mark) |m| {
            style(w, switch (m[0]) {
                'A', 'U' => "new",
                '!', 'D' => "removed",
                else => "changed",
            }, true);
            _ = named(label(line, m, false), "mark");
        }
        g.gtk_widget_set_tooltip_text(w, try z(api, s));
        _ = g.g_signal_connect_data(w, "clicked", @ptrCast(&selectFile), 0, null, 0);
        if (first_button == null) first_button = w;
    }
    g.gtk_widget_show_all(root);
}
fn quit(_: W, _: usize) callconv(.c) void {
    profile.shutdown();
    github.shutdown();
    g.gtk_main_quit();
}
fn z(api: *Api, s: S) ![:0]const u8 {
    return api.a.dupeSentinel(u8, s, 0);
}
fn call(api: *Api, op: S, args: anytype, write: bool) !j.Json {
    api.params = try std.json.parseFromSliceLeaky(j.Json, api.a, try api.json(args), .{});
    return std.json.parseFromSliceLeaky(j.Json, api.a, try api.run(op, write), .{});
}
fn confirm(api: *Api, msg: S) !bool {
    const d = g.gtk_message_dialog_new(window, 3, 1, 4, "%s", (try z(api, msg)).ptr);
    defer g.gtk_widget_destroy(d);
    return g.gtk_dialog_run(d) == -8;
}
fn log(api: *Api, limit: usize) !void {
    const entries = j.array(try call(api, "log", .{ .limit = try std.fmt.allocPrint(api.a, "{d}", .{limit}) }, false), "commits");
    const rows = reset(commits, &history_content);
    g.gtk_combo_box_text_remove_all(rev_a);
    g.gtk_combo_box_text_remove_all(rev_b);
    for (entries, 0..) |item, i| {
        const id = try z(api, j.str(item, "hash"));
        const short = try z(api, j.str(item, "shortHash"));
        for ([_]W{ rev_a, rev_b }) |w| g.gtk_combo_box_text_append(w, id, short);
        const caption = try std.fmt.allocPrintSentinel(api.a, "{s}   {s}\n{s}", .{ short, j.str(item, "author"), j.str(item, "subject") }, 0);
        const w = pack(rows, g.gtk_button_new_with_label(caption), false);
        g.gtk_button_set_alignment(w, 0, 0.5);
        _ = g.g_signal_connect_data(w, "clicked", @ptrCast(&selectCommit), i, null, 0);
    }
    loaded = entries.len;
    if (loaded > 0) {
        g.gtk_combo_box_set_active(rev_a, if (loaded > 1) 1 else 0);
        g.gtk_combo_box_set_active(rev_b, 0);
    }
    g.gtk_widget_show_all(rows);
    updateCompareButton();
}
fn updateCompareButton() void {
    g.gtk_widget_set_sensitive(tabs[2], @intFromBool(loaded > 1));
}
fn refresh(api: *Api) !void {
    const check = try call(api, "check", .{}, false);
    const repo = j.yes(check, "isRepository");
    repo_open = repo;
    g.gtk_entry_set_text(path, try z(api, api.cwd));
    g.gtk_label_set_text(repo_title, try z(api, api.cwd[(if (std.mem.findScalarLast(u8, api.cwd, 47)) |pos| pos + 1 else 0)..]));
    g.gtk_label_set_text(filename, "");
    tab(0);
    side(section);
    for (rail[0..2]) |w| g.gtk_widget_set_sensitive(w, @intFromBool(repo));
    g.gtk_widget_set_sensitive(remote_actions, @intFromBool(repo));
    g.gtk_widget_set_visible(init_button, @intFromBool(!repo));
    g.gtk_widget_set_visible(clone_button, @intFromBool(!repo));
    text(status, "");
    text(view, "");
    const id = j.field(try call(api, "identity", .{ .cwd = api.cwd }, false), "identity");
    g.gtk_entry_set_text(name, try z(api, j.str(id, "name")));
    g.gtk_entry_set_text(email, try z(api, j.str(id, "email")));
    if (!repo) {
        g.gtk_label_set_text(info, "Thư mục chưa có Git. Chọn Khởi tạo Git để tạo nhánh main.");
        return;
    }
    const state = j.field(try call(api, "status", .{}, false), "status");
    var out: std.ArrayList(u8) = .empty;
    const branch = j.str(state, "branch");
    try out.print(api.a, "Nhánh  {s}\n", .{if (branch.len == 0) "HEAD" else branch});
    const upstream = j.str(state, "upstream");
    if (upstream.len > 0) {
        try out.print(api.a, "Upstream  {s}   ↑ {d}   ↓ {d}\n", .{ upstream, j.field(state, "ahead").integer, j.field(state, "behind").integer });
    }
    for ([_]S{ "conflicted", "staged", "unstaged", "untracked" }, [_]S{ "Xung đột", "Đã stage", "Chưa stage", "Tệp mới" }) |key, title| {
        const group = j.array(state, key);
        try out.print(api.a, "\n{s} ({d})\n", .{ title, group.len });
        for (group) |file| try out.print(api.a, "  {s}\n", .{file.string});
    }
    text(status, out.items);
    try buildTree(api, state);
    try log(api, 50);
    g.gtk_widget_set_visible(placeholder, 1);
    g.gtk_widget_set_visible(editor_panes, 0);
    g.gtk_label_set_text(info, try std.fmt.allocPrintSentinel(api.a, "⑂   {s}      ·      {d} tệp thay đổi      ·      {d} đã stage", .{ if (branch.len == 0) "HEAD" else branch, j.array(state, "files").len, j.array(state, "staged").len }, 0));
}
var current: [4096]u8 = undefined;
fn chooserAvailable() bool {
    const source = g.g_settings_schema_source_get_default() orelse return false;
    const schema = g.g_settings_schema_source_lookup(source, "org.gtk.Settings.FileChooser", 1) orelse return false;
    g.g_settings_schema_unref(schema);
    return true;
}
fn choose(api: *Api) !void {
    if (!chooserAvailable()) {
        api.message = "Thiếu cấu hình GTK. Hãy nhập đường dẫn rồi nhấn Kiểm tra.";
        return error.MissingChooserSchema;
    }
    const d = g.gtk_file_chooser_dialog_new("Chọn thư mục Git", window, 2, "Hủy", @as(c_int, -6), "Mở", @as(c_int, -3), @as(?Z, null));
    defer g.gtk_widget_destroy(d);
    const start = if (test_response != 0) host.env("GIT_GUI_TEST_FOLDER") else api.cwd;
    _ = g.gtk_file_chooser_set_current_folder(d, try z(api, start));
    if (test_response != 0) _ = g.g_timeout_add(300, &respondToDialog, d);
    if (g.gtk_dialog_run(d) != -3) return;
    const ptr = g.gtk_file_chooser_get_filename(d) orelse return;
    defer g.g_free(@ptrCast(ptr));
    const chosen = std.mem.span(ptr);
    if (!std.unicode.utf8ValidateSlice(chosen)) return error.InvalidUtf8;
    api.cwd = try host.resolve(api, chosen);
    _ = try call(api, "check", .{}, false);
    try setRepo(api);
    g.gtk_entry_set_text(message, "");
    try refresh(api);
}
fn setRepo(api: *Api) !void {
    if (api.cwd.len >= current.len) return error.PathTooLong;
    @memmove(current[0..api.cwd.len], api.cwd);
    base.cwd = current[0..api.cwd.len];
}
const RemoteJob = struct {
    api: *Api,
    action: Action,
    source: S = "",
    destination: S = "",
    progress: W = undefined,
    result: anyerror!j.Json = undefined,
    done: bool = false,

    fn run(job: *RemoteJob) void {
        job.result = call(job.api, @tagName(job.action), .{ .source = job.source, .destination = job.destination }, true);
        _ = g.g_idle_add(&finished, job);
    }
    fn finished(data: ?*anyopaque) callconv(.c) c_int {
        const job: *RemoteJob = @ptrCast(@alignCast(data.?));
        job.done = true;
        g.gtk_dialog_response(job.progress, -3);
        return 0;
    }
};
fn cloneInputs(api: *Api, job: *RemoteJob) !bool {
    const dialog = g.gtk_dialog_new_with_buttons("Clone repo", window, 3, "Hủy", @as(c_int, -6), "Clone", @as(c_int, -3), @as(?Z, null));
    defer g.gtk_widget_destroy(dialog);
    g.gtk_window_set_default_size(dialog, 500, -1);
    const form = g.gtk_dialog_get_content_area(dialog);
    g.gtk_container_set_border_width(form, 12);
    _ = label(form, "Địa chỉ repo", false);
    const source = entry(form, "URL HTTPS, SSH hoặc đường dẫn cục bộ", 0);
    _ = label(form, "Đường dẫn thư mục đích mới", false);
    const destination = entry(form, "", 0);
    g.gtk_entry_set_text(destination, try std.fmt.allocPrintSentinel(api.a, "{s}/", .{std.mem.trimEnd(u8, api.cwd, "/")}, 0));
    g.gtk_entry_set_activates_default(source, 1);
    g.gtk_entry_set_activates_default(destination, 1);
    g.gtk_dialog_set_default_response(dialog, -3);
    g.gtk_widget_show_all(form);
    if (test_response != 0) {
        g.gtk_entry_set_text(source, try z(api, host.env("GIT_GUI_TEST_REMOTE")));
        g.gtk_entry_set_text(destination, try z(api, host.env("GIT_GUI_TEST_CLONE")));
        _ = g.g_timeout_add(300, &respondToDialog, dialog);
    }
    if (g.gtk_dialog_run(dialog) != -3) return false;
    job.source = try api.a.dupe(u8, input(source));
    job.destination = try api.a.dupe(u8, input(destination));
    return true;
}
fn remoteAction(api: *Api, action: Action) !void {
    var job = RemoteJob{ .api = api, .action = action };
    if (action == .clone and !try cloneInputs(api, &job)) return;
    const title: Z = switch (action) {
        .clone => "Đang clone repo…",
        .fetch => "Đang fetch…",
        .pull => "Đang pull…",
        .push => "Đang push…",
        else => unreachable,
    };
    const progress = g.gtk_dialog_new_with_buttons(title, window, 1, null);
    defer g.gtk_widget_destroy(progress);
    job.progress = progress;
    g.gtk_window_set_deletable(progress, 0);
    const content = g.gtk_dialog_get_content_area(progress);
    g.gtk_container_set_border_width(content, 16);
    const line = row(content);
    g.gtk_spinner_start(pack(line, g.gtk_spinner_new(), false));
    _ = label(line, title, false);
    g.gtk_widget_show_all(content);
    // shortcut: wait for Git to finish, add subprocess cancellation if the dialog needs a cancel action.
    const worker = try std.Thread.spawn(.{}, RemoteJob.run, .{&job});
    while (!job.done) _ = g.gtk_dialog_run(progress);
    worker.join();
    _ = job.result catch |err| {
        // A failed pull can still have fetched new remote refs.
        const detail = api.message;
        if (action != .clone) refresh(api) catch {};
        api.message = detail;
        return err;
    };
    if (action == .clone) {
        try setRepo(api);
        side(0);
        g.gtk_entry_set_text(message, "");
    }
    try refresh(api);
    g.gtk_label_set_text(info, try std.fmt.allocPrintSentinel(api.a, "Git {s} hoàn tất.", .{@tagName(action)}, 0));
}
fn act(api: *Api, action: Action) !void {
    if (action != .refresh and action != .open and action != .clone and action != .github_account and action != .github_profile and !p.eq(input(path), base.cwd)) {
        api.message = "Nhấn Kiểm tra trước khi thao tác trên thư mục mới.";
        return error.CheckDirectoryFirst;
    }
    const file = std.mem.span(g.gtk_label_get_text(filename));
    const from = selected(rev_a);
    const to = selected(rev_b);
    switch (action) {
        .open => return choose(api),
        .clone, .fetch, .pull, .push => return remoteAction(api, action),
        .github_account => return github.open(window),
        .github_profile => {
            side(2);
            profile.load();
            return;
        },
        .explorer => side(0),
        .git => side(1),
        .theme => {
            light = !light;
            theme();
        },
        .config => g.gtk_widget_set_visible(config, @intFromBool(g.gtk_widget_get_visible(config) == 0)),
        .refresh => {
            if (input(path).len != 0 and !p.eq(input(path), base.cwd)) {
                api.cwd = try host.resolve(api, input(path));
                _ = try call(api, "check", .{}, false);
                try setRepo(api);
                g.gtk_entry_set_text(message, "");
            }
            return refresh(api);
        },
        .init => {
            _ = try call(api, "init", .{}, true);
        },
        .save => {
            if (!try confirm(api, "Lưu tên và email này vào cấu hình Git toàn cục?")) return;
            _ = try call(api, "identity", .{ .name = input(name), .email = input(email) }, true);
        },
        .stage_all => {
            _ = try call(api, "add", .{ .all = true }, true);
        },
        .stage => {
            if (file.len == 0) return error.NoFile;
            _ = try call(api, "add", .{ .paths = [_]S{file} }, true);
        },
        .commit => {
            _ = try call(api, "commit", .{ .message = input(message) }, true);
            g.gtk_entry_set_text(message, "");
        },
        .history, .more => return log(api, if (action == .more) @min(1000, loaded + 50) else 50),
        .code, .blame => {
            tab(if (action == .code) 0 else 1);
            if (file.len == 0) {
                g.gtk_widget_set_visible(placeholder, 1);
                g.gtk_widget_set_visible(editor_panes, 0);
                return;
            }
            g.gtk_label_set_text(info, try z(api, file));
            if (action == .code) {
                const result = try call(api, "explorer", .{ .file = file }, false);
                try diff_view.syntax(base.a, view, j.str(result, "code"), file);
                try annotate(api, file);
            } else {
                const result = try call(api, "blame", .{ .file = file, .lineStart = input(first), .lineEnd = input(last) }, false);
                var out: std.ArrayList(u8) = .empty;
                for (j.array(result, "lines")) |line| try out.print(api.a, "{d:5}  {s}  │ {s}\n", .{ j.field(line, "finalLine").integer, try commitNote(api.a, line), j.str(line, "content") });
                text(view, out.items);
            }
            return;
        },
        .inspect, .compare, .staged, .worktree => {
            tab(if (action == .compare) 2 else 3);
            const mode: S = switch (action) {
                .inspect => "commit",
                .compare => "commits",
                else => @tagName(action),
            };
            g.gtk_widget_set_sensitive(filter, @intFromBool(file.len > 0));
            const limit_file = action == .compare and file.len > 0 and g.gtk_toggle_button_get_active(filter) != 0;
            const result = try call(api, "diff", .{ .mode = mode, .from = from, .to = to, .path = if (limit_file) file else @as(S, "") }, false);
            const diff = j.str(j.field(result, "diff"), "raw");
            g.gtk_widget_set_visible(right_scroll, @intFromBool(diff.len > 0));
            try diff_view.splitDiff(api.a, view, second, diff);
            g.gtk_label_set_text(info, "Trước  →  Sau");
            return;
        },
        .restore_file, .restore_repo => {
            const one = action == .restore_file;
            if (from.len == 0 or (one and file.len == 0)) return error.MissingSelection;
            const question = try std.fmt.allocPrint(api.a, "Khôi phục {s} về {s}?\nCả vùng stage và thư mục làm việc sẽ thay đổi.", .{ if (one) file else api.cwd, from });
            if (!try confirm(api, question)) return;
            _ = try call(api, "restore", .{ .scope = @as(S, if (one) "file" else "repo"), .file = file, .hash = from }, true);
        },
    }
    if (action == .theme or action == .git or action == .explorer or action == .config) return;
    try refresh(api);
}
fn perform(action: Action) bool {
    var arena = std.heap.ArenaAllocator.init(std.heap.page_allocator);
    defer arena.deinit();
    var api = base;
    api.a = arena.allocator();
    g.gtk_widget_set_tooltip_text(info, null);
    act(&api, action) catch |err| {
        const msg = if (api.message.len > 0) api.message else @errorName(err);
        const caption = z(&api, msg) catch return false;
        g.gtk_label_set_text(info, caption);
        g.gtk_widget_set_tooltip_text(info, caption);
        std.log.err("{s}", .{msg});
        return false;
    };
    return true;
}
fn clicked(_: W, id: usize) callconv(.c) void {
    _ = perform(@fromBackingInt(@intCast(id)));
}
var test_response: c_int = 0;
fn respondToDialog(ptr: ?*anyopaque) callconv(.c) c_int {
    g.gtk_dialog_response(@ptrCast(ptr.?), test_response);
    return 0;
}
fn smoke(_: ?*anyopaque) callconv(.c) c_int {
    if (perform(.refresh)) if (first_button) |w| {
        selectFile(w, 0);
    };
    if (notes.len != 2 or active_line != 0 or std.mem.find(u8, notes[0], "first") == null) {
        g.gtk_widget_destroy(window);
        return 0;
    }
    var next: g.Iter = undefined;
    g.gtk_text_buffer_get_iter_at_line(view, &next, 1);
    g.gtk_text_buffer_place_cursor(view, &next);
    _ = updateNote(null);
    smoke_ok = active_line == 1 and std.mem.find(u8, notes[1], "second") != null and perform(.theme) and perform(.git) and perform(.code) and perform(.blame) and perform(.inspect) and perform(.compare) and perform(.worktree) and perform(.staged);
    smoke_ok = smoke_ok and g.gtk_widget_get_visible(profile_area) == 0 and perform(.github_profile) and
        g.gtk_widget_get_visible(profile_area) != 0 and profile.smoke("Git GUI Smoke") and profile.smokeRepositories() and
        perform(.push) and perform(.fetch);
    smoke_ok = smoke_ok and perform(.explorer) and g.gtk_widget_get_visible(profile_area) == 0;
    test_response = -6;
    smoke_ok = smoke_ok and perform(.open) and !p.eq(base.cwd, host.env("GIT_GUI_TEST_FOLDER"));
    test_response = -3;
    smoke_ok = smoke_ok and perform(.open) and p.eq(base.cwd, host.env("GIT_GUI_TEST_FOLDER")) and perform(.refresh);
    smoke_ok = smoke_ok and perform(.clone) and p.eq(base.cwd, host.env("GIT_GUI_TEST_CLONE")) and perform(.pull);
    test_response = 0;
    smoke_ok = smoke_ok and perform(.github_profile) and profile.smoke("Git GUI Smoke") and
        github.smokeLogout(window, base.a) and !profile.smoke("Git GUI Smoke");
    g.gtk_widget_destroy(window);
    return 0;
}
extern "c" fn setenv(Z, Z, c_int) c_int;
pub fn main(init: std.process.Init) !void {
    base = try host.setup(init.arena.allocator(), init.io);
    // GTK modifies the process environment. Spawn Git with the startup snapshot.
    base.environ = init.environ_map;
    std.debug.print("Git GUI · GTK 3\n", .{});
    _ = try call(&base, "check", .{}, false);
    try setRepo(&base);
    // Nix keeps GTK schemas outside the standard XDG data directories.
    const dirs = @import("desktop").schema_dirs;
    if (dirs.len > 0) {
        const existing = host.env("XDG_DATA_DIRS");
        const search = try std.fmt.allocPrintSentinel(base.a, "{s}:{s}", .{ dirs, if (existing.len == 0) "/usr/local/share:/usr/share" else existing }, 0);
        if (setenv("XDG_DATA_DIRS", search, 1) != 0) return error.SetDataDirs;
    }
    if (g.gtk_init_check(null, null) == 0) return error.NoGraphicalDisplay;
    layout();
    g.gtk_entry_set_text(path, try z(&base, base.cwd));
    const testing = p.eq(host.env("GIT_GUI_SMOKE"), "1");
    if (testing) {
        _ = g.g_idle_add(&smoke, null);
    } else _ = perform(.refresh);
    g.gtk_main();
    if (testing and !smoke_ok) return error.NativeSmokeFailed;
}
test "status groups renames, conflicts and upstream divergence" {
    var arena = std.heap.ArenaAllocator.init(std.testing.allocator);
    defer arena.deinit();
    const result = try p.status(arena.allocator(), "## main...origin/main,stable [ahead 2, behind 3]\x00R  new name\x00old name\x00UU conflict\x00?? new\x00");
    try std.testing.expectEqualStrings("origin/main,stable", result.upstream.?);
    try std.testing.expectEqual(@as(usize, 2), result.ahead);
    try std.testing.expectEqual(@as(usize, 3), result.behind);
    try std.testing.expectEqualStrings("old name", result.files[0].oldPath.?);
    try std.testing.expectEqualStrings("conflict", result.conflicted[0]);
    try std.testing.expectEqualStrings("new", result.untracked[0]);
}

test "diff counts content resembling file headers" {
    var arena = std.heap.ArenaAllocator.init(std.testing.allocator);
    defer arena.deinit();
    const diffs = try p.diff(arena.allocator(), "diff --git a/a b/a\n--- a/a\n+++ b/a\n@@ -1 +1,2 @@\n--- text\n+++ text\n+new\n");
    try std.testing.expectEqualStrings("a", diffs[0].path);
    try std.testing.expectEqual(@as(usize, 2), diffs[0].additions);
    try std.testing.expectEqual(@as(usize, 1), diffs[0].deletions);
    try std.testing.expectEqual(@as(usize, 2), diffs[0].hunks[0].newLines);
}

test "native Git operations preserve dirty files and stage a clean restore" {
    const io = std.testing.io;
    var tmp = std.testing.tmpDir(.{});
    defer tmp.cleanup();
    var arena = std.heap.ArenaAllocator.init(std.testing.allocator);
    defer arena.deinit();
    var buf: [4096]u8 = undefined;
    const root = buf[0..try tmp.dir.realPath(io, &buf)];
    var api = Api{ .a = arena.allocator(), .cwd = root, .roots = &.{root}, .io = io };
    _ = try command.run(&api, &.{ "init", "-b", "main" });
    _ = try command.run(&api, &.{ "config", "user.name", "Test" });
    _ = try command.run(&api, &.{ "config", "user.email", "test@example.test" });
    _ = try command.run(&api, &.{ "config", "commit.gpgSign", "false" });
    _ = try command.run(&api, &.{ "config", "core.hooksPath", "/dev/null" });
    try tmp.dir.writeFile(io, .{ .sub_path = "demo.txt", .data = "old" });
    _ = try call(&api, "add", .{ .all = true }, true);
    const first_commit = try call(&api, "commit", .{ .message = "first" }, true);
    const restore = .{ .hash = j.str(j.field(first_commit, "commit"), "hash"), .scope = "file", .file = "demo.txt" };
    try tmp.dir.writeFile(io, .{ .sub_path = "demo.txt", .data = "new" });
    try std.testing.expectError(error.Rejected, call(&api, "restore", restore, true));
    _ = try call(&api, "add", .{ .paths = [_]S{"demo.txt"} }, true);
    try std.testing.expectError(error.Rejected, call(&api, "restore", restore, true));
    _ = try call(&api, "commit", .{ .message = "second" }, true);
    _ = try call(&api, "restore", restore, true);
    try std.testing.expectEqualStrings("old", try command.run(&api, &.{ "show", ":demo.txt" }));
    try std.testing.expectEqualStrings("old", j.str(try call(&api, "explorer", .{ .file = "demo.txt" }, false), "code"));
}

test "remote Git operations clone, publish a branch, fetch and fast-forward" {
    const io = std.testing.io;
    var tmp = std.testing.tmpDir(.{});
    defer tmp.cleanup();
    var arena = std.heap.ArenaAllocator.init(std.testing.allocator);
    defer arena.deinit();
    const a = arena.allocator();
    var buf: [4096]u8 = undefined;
    const root = buf[0..try tmp.dir.realPath(io, &buf)];
    var api = Api{ .a = a, .cwd = root, .roots = &.{root}, .io = io };
    _ = try command.run(&api, &.{ "init", "--bare", "-b", "main", "remote.git" });
    _ = try command.run(&api, &.{ "init", "-b", "main", "local" });
    const local = try std.fs.path.join(a, &.{ root, "local" });
    const origin = try std.fs.path.join(a, &.{ root, "remote.git" });
    api.cwd = local;
    try std.testing.expectError(error.Rejected, call(&api, "fetch", .{}, true));
    _ = try command.run(&api, &.{ "remote", "add", "origin", origin });
    _ = try command.run(&api, &.{ "-c", "user.name=Test", "-c", "user.email=test@example.test", "-c", "commit.gpgSign=false", "-c", "core.hooksPath=/dev/null", "commit", "--allow-empty", "-m", "start" });
    _ = try call(&api, "push", .{}, true);
    const start = try command.run(&api, &.{ "rev-parse", "HEAD" });
    try std.testing.expectEqualStrings(start, try command.run(&api, &.{ "rev-parse", "@{upstream}" }));

    api.cwd = root;
    try std.testing.expectError(error.Rejected, call(&api, "clone", .{ .source = origin, .destination = "local" }, true));
    try std.testing.expectError(error.Forbidden, call(&api, "clone", .{ .source = origin, .destination = "../outside" }, true));
    _ = try call(&api, "clone", .{ .source = origin, .destination = "bản sao" }, true);
    try std.testing.expectEqualStrings("bản sao", std.fs.path.basename(api.cwd));
    try std.testing.expectEqualStrings(start, try command.run(&api, &.{ "rev-parse", "HEAD" }));
    _ = try command.run(&api, &.{ "-c", "user.name=Test", "-c", "user.email=test@example.test", "-c", "commit.gpgSign=false", "-c", "core.hooksPath=/dev/null", "commit", "--allow-empty", "-m", "remote update" });
    _ = try call(&api, "push", .{}, true);
    const updated = try command.run(&api, &.{ "rev-parse", "HEAD" });

    api.cwd = local;
    _ = try call(&api, "fetch", .{}, true);
    try std.testing.expectEqualStrings(start, try command.run(&api, &.{ "rev-parse", "HEAD" }));
    try std.testing.expectEqualStrings(updated, try command.run(&api, &.{ "rev-parse", "@{upstream}" }));
    _ = try call(&api, "pull", .{}, true);
    try std.testing.expectEqualStrings(updated, try command.run(&api, &.{ "rev-parse", "HEAD" }));
}

test "Explorer sorts folders before files at each level" {
    try std.testing.expect(treeLess({}, .{ .string = "src/main.zig" }, .{ .string = "README.md" }));
    try std.testing.expect(treeLess({}, .{ .string = "src/util/a.zig" }, .{ .string = "src/api.zig" }));
}

test "file icons match the original extension colors regardless of case" {
    try std.testing.expectEqualStrings(std.mem.span(icons.file("a.js")), std.mem.span(icons.file("src.TEST.JS")));
    try std.testing.expect(std.mem.find(u8, std.mem.span(icons.file("main.zig")), "#f7a941") != null);
    try std.testing.expectEqualStrings("≡", std.mem.span(icons.file("unknown.xyz")));
}
