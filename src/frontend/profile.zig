const std = @import("std");
const g = @import("gtk.zig");
const github = @import("github.zig");
const j = @import("../common.zig");
const W = g.W;
const Z = g.Z;
const S = []const u8;
const repo_fields = " fragment Repo on Repository { nameWithOwner description isPrivate stargazerCount primaryLanguage { name } }";
const query =
    \\query {
    \\  viewer {
    \\    login name bio avatarUrl(size: 96)
    \\    pinnedItems(first: 6, types: [REPOSITORY]) { nodes { ...Repo } }
    \\    repositories(first: 6, ownerAffiliations: [OWNER], orderBy: {field: PUSHED_AT, direction: DESC}) {
    \\      nodes { ...Repo }
    \\    }
    \\    contributionsCollection {
    \\      contributionCalendar { totalContributions weeks { contributionDays { date contributionCount } } }
    \\      totalIssueContributions totalPullRequestContributions totalRepositoryContributions
    \\      commitContributionsByRepository(maxRepositories: 4) {
    \\        repository { ...Repo }
    \\        contributions(first: 1) { totalCount }
    \\      }
    \\      repositoryContributions(first: 2) { nodes { occurredAt repository { ...Repo } } }
    \\    }
    \\  }
    \\}
++ repo_fields;
const repos_query =
    \\query RepositoryPage($after: String) {
    \\  viewer {
    \\    repositories(first: 24, after: $after, ownerAffiliations: [OWNER], orderBy: {field: PUSHED_AT, direction: DESC}) {
    \\      nodes { ...Repo }
    \\      pageInfo { hasNextPage endCursor }
    \\    }
    \\  }
    \\}
++ repo_fields;

var body: W = undefined;
var content: ?W = null;
var child: ?W = null;
var display_name: ?W = null;
var repos_button: ?W = null;
var repos: ?struct {
    cards: W,
    next: W,
    status: W,
    cursor: ?[:0]u8 = null,
    shown: usize = 0,
} = null;

pub fn view(parent: W) void {
    const scroll = g.gtk_scrolled_window_new(null, null);
    g.gtk_scrolled_window_set_policy(scroll, 2, 1);
    g.gtk_box_pack_start(parent, scroll, 1, 1, 0);
    body = g.gtk_box_new(1, 0);
    g.gtk_container_set_border_width(body, 24);
    g.gtk_container_add(scroll, body);
}

pub fn load() void {
    shutdown();
    showMessage("Đang tải hồ sơ GitHub…");
    request(&.{ "api", "--hostname", "github.com", "graphql", "-f", "query=" ++ query }) catch |err| {
        showMessage(if (err == error.ExecutableNotFound) "Cần cài GitHub CLI (gh) để xem hồ sơ." else "Không thể chạy GitHub CLI (gh).");
    };
}

fn request(args: []const Z) !void {
    const process = try github.launch(args, false);
    child = process;
    g.g_subprocess_communicate_utf8_async(process, null, null, &loaded, null);
}

pub fn shutdown() void {
    if (child) |process| g.g_subprocess_force_exit(process);
    child = null;
}

fn loaded(process: W, result: W, _: ?*anyopaque) callconv(.c) void {
    var stdout: ?[*:0]u8 = null;
    const ok = g.g_subprocess_communicate_utf8_finish(process, result, &stdout, null, null);
    defer g.g_object_unref(process);
    defer if (stdout) |ptr| g.g_free(ptr);
    if (child != process) return;
    child = null;
    if (ok != 0) if (stdout) |ptr| {
        var arena = std.heap.ArenaAllocator.init(std.heap.page_allocator);
        defer arena.deinit();
        const data = std.mem.span(ptr);
        const rendered = if (repos == null) render(arena.allocator(), data) else renderRepositoryPage(arena.allocator(), data);
        if (rendered) |_| return else |_| {}
    };
    if (repos) |list| {
        g.gtk_label_set_text(list.status, "Không tải được repo. Hãy thử lại.");
        g.gtk_widget_set_sensitive(list.next, 1);
        return;
    }
    showMessage("Không tải được hồ sơ. Mở Tài khoản GitHub để kiểm tra đăng nhập hoặc thử làm mới.");
}

fn box(parent: W, orientation: c_int, spacing: c_int, grow: bool, class: ?Z) W {
    const w = g.gtk_box_new(orientation, spacing);
    if (class) |name| css(w, name);
    g.gtk_box_pack_start(parent, w, @intFromBool(grow), 1, 0);
    return w;
}

fn css(w: W, class: Z) void {
    g.gtk_style_context_add_class(g.gtk_widget_get_style_context(w), class);
}

fn label(parent: W, title: Z, class: ?Z) W {
    const w = g.gtk_label_new(title);
    if (class) |name| css(w, name);
    g.gtk_label_set_xalign(w, 0);
    g.gtk_box_pack_start(parent, w, 0, 1, 0);
    return w;
}

fn wrap(w: W) void {
    g.gtk_label_set_line_wrap(w, 1);
    g.gtk_label_set_max_width_chars(w, 40);
}

fn reset() W {
    display_name = null;
    repos_button = null;
    if (repos) |list| if (list.cursor) |cursor| std.heap.page_allocator.free(cursor);
    repos = null;
    if (content) |old| g.gtk_widget_destroy(old);
    const w = box(body, 1, 16, false, null);
    content = w;
    return w;
}

fn showMessage(message: Z) void {
    const w = reset();
    wrap(label(box(w, 1, 6, false, "profile-card"), message, "profile-muted"));
    g.gtk_widget_show_all(w);
}

fn button(parent: W, title: Z, handler: *const fn (W, usize) callconv(.c) void) W {
    const w = g.gtk_button_new_with_label(title);
    g.gtk_widget_set_halign(w, 1);
    g.gtk_box_pack_start(parent, w, 0, 1, 0);
    _ = g.g_signal_connect_data(w, "clicked", @ptrCast(handler), 0, null, 0);
    return w;
}

fn count(v: j.Json, key: S) u32 {
    const value = j.field(v, key);
    return if (value == .integer) std.math.cast(u32, value.integer) orelse 0 else 0;
}

fn viewerFromJson(a: std.mem.Allocator, raw: S) !j.Json {
    if (raw.len > 1024 * 1024) return error.ProfileTooLarge;
    const json = try std.json.parseFromSliceLeaky(j.Json, a, raw, .{});
    return j.field(j.field(json, "data"), "viewer");
}

fn render(a: std.mem.Allocator, raw: S) !void {
    const viewer = try viewerFromJson(a, raw);
    const login = j.str(viewer, "login");
    if (login.len == 0 or !std.ascii.isAlphanumeric(login[0])) return error.MissingProfile;
    const w = reset();

    const header = box(w, 0, 20, false, "profile-banner");
    const avatar = box(header, 0, 0, false, "profile-avatar");
    g.gtk_widget_set_size_request(avatar, 84, 84);
    g.gtk_widget_set_valign(avatar, 3);
    const initial = [_:0]u8{std.ascii.toUpper(login[0])};
    const fallback = g.gtk_label_new(&initial);
    g.gtk_box_pack_start(avatar, fallback, 1, 1, 0);
    const identity = box(header, 1, 4, true, null);
    const name = j.str(viewer, "name");
    const name_label = label(identity, try a.dupeSentinel(u8, if (name.len > 0) name else login, 0), "profile-name");
    wrap(name_label);
    _ = label(identity, try std.fmt.allocPrintSentinel(a, "@{s}", .{login}, 0), "profile-muted");
    const bio = j.str(viewer, "bio");
    if (bio.len > 0) wrap(label(identity, try a.dupeSentinel(u8, bio, 0), null));
    repos_button = button(identity, "Xem tất cả repo", &openRepositories);

    const contributions = j.field(viewer, "contributionsCollection");
    const summary = box(w, 0, 16, false, null);
    const activity = box(summary, 1, 6, true, "profile-card");
    try chart(a, activity, j.field(contributions, "contributionCalendar"));
    const details = box(summary, 1, 8, false, "profile-card");
    g.gtk_widget_set_size_request(details, 245, -1);
    try activityDetails(a, details, contributions);

    const pinned = j.array(j.field(viewer, "pinnedItems"), "nodes");
    const repositories = if (pinned.len > 0) pinned else j.array(j.field(viewer, "repositories"), "nodes");
    _ = label(w, if (pinned.len > 0) "Repo ghim" else "Repo gần đây", "profile-heading");
    if (repositories.len == 0) _ = label(w, "Chưa có repo để hiển thị.", "profile-muted");
    try repoCards(a, w, repositories[0..@min(6, repositories.len)]);
    g.gtk_widget_show_all(w);
    display_name = name_label;
    loadAvatar(a, fallback, j.str(viewer, "avatarUrl")) catch {};
}

fn repoCards(a: std.mem.Allocator, parent: W, repositories: []const j.Json) !void {
    var pair: W = undefined;
    for (repositories, 0..) |repo, i| {
        if (i % 2 == 0) {
            pair = box(parent, 0, 12, false, null);
            g.gtk_box_set_homogeneous(pair, 1);
        }
        const card = box(pair, 1, 5, true, "profile-card");
        const expand = try repoDetails(a, card, repo, try a.dupeSentinel(u8, j.str(repo, "nameWithOwner"), 0));
        g.gtk_expander_set_expanded(expand, 1);
    }
}

fn repoDetails(a: std.mem.Allocator, parent: W, repo: j.Json, title: Z) !W {
    const expand = g.gtk_expander_new("");
    const caption = g.gtk_label_new(title);
    g.gtk_label_set_xalign(caption, 0);
    g.gtk_label_set_max_width_chars(caption, 38);
    g.gtk_label_set_ellipsize(caption, 3);
    g.gtk_expander_set_label_widget(expand, caption);
    g.gtk_widget_set_tooltip_text(expand, title);
    css(expand, "profile-repo");
    g.gtk_box_pack_start(parent, expand, 0, 1, 0);
    const details = g.gtk_box_new(1, 5);
    g.gtk_container_add(expand, details);
    const description = j.str(repo, "description");
    if (description.len > 0) wrap(label(details, try a.dupeSentinel(u8, description, 0), "profile-muted"));
    const language = j.str(j.field(repo, "primaryLanguage"), "name");
    wrap(label(details, try std.fmt.allocPrintSentinel(a, "{s}  ·  ★ {d}{s}{s}", .{
        if (j.yes(repo, "isPrivate")) "Riêng tư" else "Công khai",
        count(repo, "stargazerCount"),
        if (language.len > 0) "  ·  " else "",
        language,
    }, 0), "profile-muted"));
    return expand;
}

fn openRepositories(_: W, _: usize) callconv(.c) void {
    shutdown();
    const w = reset();
    _ = button(w, "← Hồ sơ", &backToProfile);
    _ = label(w, "Tất cả repo", "profile-heading");
    repos = .{
        .cards = box(w, 1, 12, false, null),
        .next = button(w, "Tải thêm", &loadRepositories),
        .status = label(w, "", "profile-muted"),
    };
    g.gtk_widget_show_all(w);
    loadRepositories(repos.?.next, 0);
}

fn backToProfile(_: W, _: usize) callconv(.c) void {
    load();
}

fn loadRepositories(_: W, _: usize) callconv(.c) void {
    const list = repos orelse return;
    if (child != null) return;
    const args = [_]Z{ "api", "--hostname", "github.com", "graphql", "-f", "query=" ++ repos_query };
    const result = if (list.cursor) |cursor| blk: {
        const a = std.heap.page_allocator;
        const after = std.fmt.allocPrintSentinel(a, "after={s}", .{cursor}, 0) catch return;
        defer a.free(after);
        break :blk request(&(args ++ [_]Z{ "-f", after }));
    } else request(&args);
    result catch {
        g.gtk_label_set_text(list.status, "Không tải được repo. Hãy thử lại.");
        return;
    };
    g.gtk_widget_set_sensitive(list.next, 0);
    g.gtk_label_set_text(list.status, "Đang tải repo…");
}

fn renderRepositoryPage(a: std.mem.Allocator, raw: S) !void {
    const list = &repos.?;
    const viewer = try viewerFromJson(a, raw);
    const connection = j.field(viewer, "repositories");
    if (connection != .object) return error.MissingRepositories;
    const nodes = j.array(connection, "nodes");
    const page = j.field(connection, "pageInfo");
    const end_cursor = j.str(page, "endCursor");
    const next_cursor = if (j.yes(page, "hasNextPage") and end_cursor.len > 0)
        try std.heap.page_allocator.dupeSentinel(u8, end_cursor, 0)
    else
        null;
    errdefer if (next_cursor) |cursor| std.heap.page_allocator.free(cursor);
    const status = try std.fmt.allocPrintSentinel(a, "Đã tải {d} repo.", .{list.shown + nodes.len}, 0);
    try repoCards(a, list.cards, nodes);
    if (list.cursor) |cursor| std.heap.page_allocator.free(cursor);
    list.cursor = next_cursor;
    list.shown += nodes.len;
    g.gtk_widget_show_all(list.cards);
    g.gtk_widget_set_sensitive(list.next, 1);
    g.gtk_widget_set_visible(list.next, @intFromBool(list.cursor != null));
    g.gtk_label_set_text(list.status, if (list.shown == 0) "Chưa có repo để hiển thị." else status);
}

const Month = struct { date: S, total: u32 = 0 };

fn months(a: std.mem.Allocator, calendar: j.Json) ![]Month {
    var totals: std.ArrayList(Month) = .empty;
    for (j.array(calendar, "weeks")) |week| {
        for (j.array(week, "contributionDays")) |day| {
            const date = j.str(day, "date");
            if (date.len != 10) continue;
            const month = date[0..7];
            if (totals.items.len == 0 or !std.mem.eql(u8, totals.items[totals.items.len - 1].date, month))
                try totals.append(a, .{ .date = month });
            totals.items[totals.items.len - 1].total +|= count(day, "contributionCount");
        }
    }
    return totals.items;
}

fn chart(a: std.mem.Allocator, parent: W, calendar: j.Json) !void {
    _ = label(parent, "Đóng góp trong năm qua", "profile-heading");
    const totals = try months(a, calendar);
    if (totals.len == 0) {
        _ = label(parent, "Chưa có dữ liệu đóng góp.", "profile-muted");
        return;
    }
    _ = label(parent, try std.fmt.allocPrintSentinel(a, "{d} lượt đóng góp", .{count(calendar, "totalContributions")}, 0), "profile-metric");
    var max: u32 = 1;
    for (totals) |month| max = @max(max, month.total);
    const bars = box(parent, 0, 5, false, null);
    g.gtk_box_set_homogeneous(bars, 1);
    for (totals) |month| {
        const column = box(bars, 1, 0, true, null);
        const track = box(column, 1, 0, true, "profile-track");
        g.gtk_widget_set_size_request(track, 10, 112);
        if (month.total > 0) {
            const bar = g.gtk_box_new(1, 0);
            css(bar, "profile-bar");
            g.gtk_widget_set_size_request(bar, -1, @intCast(@max(3, @as(u64, month.total) * 112 / max)));
            g.gtk_box_pack_end(track, bar, 0, 1, 0);
        }
        const caption = label(column, try a.dupeSentinel(u8, month.date[5..7], 0), "profile-muted");
        g.gtk_label_set_xalign(caption, 0.5);
        g.gtk_widget_set_tooltip_text(column, try std.fmt.allocPrintSentinel(a, "{s} · {d} lượt đóng góp", .{ month.date, month.total }, 0));
    }
}

fn activityDetails(a: std.mem.Allocator, parent: W, contributions: j.Json) !void {
    _ = label(parent, "Hoạt động trong năm qua", "profile-heading");
    if (contributions == .null) {
        _ = label(parent, "Chưa có dữ liệu hoạt động.", "profile-muted");
        return;
    }
    wrap(label(parent, try std.fmt.allocPrintSentinel(a, "{d} pull request  ·  {d} issue  ·  {d} repo mới", .{
        count(contributions, "totalPullRequestContributions"),
        count(contributions, "totalIssueContributions"),
        count(contributions, "totalRepositoryContributions"),
    }, 0), "profile-muted"));
    for (j.array(contributions, "commitContributionsByRepository")) |item| {
        const repo = j.field(item, "repository");
        const title = try std.fmt.allocPrintSentinel(a, "{s}  ·  {d} commit", .{
            j.str(repo, "nameWithOwner"), count(j.field(item, "contributions"), "totalCount"),
        }, 0);
        _ = try repoDetails(a, parent, repo, title);
    }
    for (j.array(j.field(contributions, "repositoryContributions"), "nodes")) |item| {
        const repo = j.field(item, "repository");
        const date = j.str(item, "occurredAt");
        const title = try std.fmt.allocPrintSentinel(a, "Tạo {s}  ·  {s}", .{ j.str(repo, "nameWithOwner"), date[0..@min(10, date.len)] }, 0);
        _ = try repoDetails(a, parent, repo, title);
    }
}

fn loadAvatar(a: std.mem.Allocator, widget: W, url: S) !void {
    if (!std.mem.startsWith(u8, url, "https://avatars.githubusercontent.com/") or std.mem.findScalar(u8, url, 0) != null) return;
    const file = g.g_file_new_for_uri(try a.dupeSentinel(u8, url, 0));
    defer g.g_object_unref(file);
    g.g_file_load_contents_async(file, null, &avatarLoaded, g.g_object_ref(widget));
}

fn avatarLoaded(file: W, result: W, data: ?*anyopaque) callconv(.c) void {
    const widget: W = @ptrCast(data.?);
    defer g.g_object_unref(widget);
    var bytes: ?[*]u8 = null;
    var len: usize = 0;
    if (g.g_file_load_contents_finish(file, result, &bytes, &len, null, null) == 0) return;
    const image_bytes = bytes orelse return;
    defer g.g_free(image_bytes);
    const parent = g.gtk_widget_get_parent(widget) orelse return;
    if (len == 0 or len > 256 * 1024) return;
    const stream = g.g_memory_input_stream_new_from_data(image_bytes, @intCast(len), null);
    defer g.g_object_unref(stream);
    const pix = g.gdk_pixbuf_new_from_stream_at_scale(stream, 80, 80, 1, null, null) orelse return;
    defer g.g_object_unref(pix);
    g.gtk_widget_destroy(widget);
    const image = g.gtk_image_new_from_pixbuf(pix);
    g.gtk_box_pack_start(parent, image, 1, 1, 0);
    g.gtk_widget_show_all(image);
}

pub fn smoke(expected: Z) bool {
    while (child != null) _ = g.g_main_context_iteration(null, 1);
    const name = display_name orelse return false;
    return std.mem.eql(u8, std.mem.span(expected), std.mem.span(g.gtk_label_get_text(name)));
}

pub fn smokeRepositories() bool {
    g.gtk_button_clicked(repos_button orelse return false);
    while (child != null) _ = g.g_main_context_iteration(null, 1);
    const list = repos orelse return false;
    if (list.shown != 1 or list.cursor == null) return false;
    g.gtk_button_clicked(list.next);
    while (child != null) _ = g.g_main_context_iteration(null, 1);
    return repos.?.shown == 2 and g.gtk_widget_get_visible(list.next) == 0;
}

test "contributions combine days from successive weeks into their calendar months" {
    var arena = std.heap.ArenaAllocator.init(std.testing.allocator);
    defer arena.deinit();
    const a = arena.allocator();
    const calendar = try std.json.parseFromSliceLeaky(j.Json, a,
        \\{"weeks":[{"contributionDays":[{"date":"2026-11-26","contributionCount":2}]},
        \\{"contributionDays":[{"date":"2026-11-30","contributionCount":3},{"date":"2026-12-01","contributionCount":1}]}]}
    , .{});
    const totals = try months(a, calendar);
    try std.testing.expectEqual(@as(usize, 2), totals.len);
    try std.testing.expectEqualStrings("2026-12", totals[1].date);
    try std.testing.expectEqual(@as(u32, 5), totals[0].total);
    try std.testing.expectEqual(@as(u32, 1), totals[1].total);
}
