const std = @import("std");
const g = @import("gtk.zig");
const host = @import("../backend/system/host.zig");
const W = g.W;
const Z = g.Z;
const Operation = enum(usize) { status, login, logout, setup };

var dialog: ?W = null;
var message: W = undefined;
var device: W = undefined;
var device_code: W = undefined;
var check_button: W = undefined;
var login_button: W = undefined;
var logout_button: W = undefined;
var setup_button: W = undefined;
var cancel_button: W = undefined;
var process: ?W = null;
var operation: Operation = .status;
var cancelled = false;
var username: [40:0]u8 = @splat(0);
pub var auth_changed: ?*const fn () void = null;

pub fn open(parent: W) void {
    const d = dialog orelse buildDialog(parent);
    if (process == null) start(.status);
    _ = g.gtk_dialog_run(d);
    g.gtk_widget_hide(d);
}

fn buildDialog(parent: W) W {
    const d = g.gtk_dialog_new_with_buttons("Tài khoản GitHub", parent, 3, "Đóng", @as(c_int, -7), @as(?Z, null));
    g.gtk_widget_set_name(d, "github-dialog");
    dialog = d;
    const body = g.gtk_dialog_get_content_area(d);
    const content = g.gtk_box_new(1, 10);
    g.gtk_container_set_border_width(content, 14);
    g.gtk_box_pack_start(body, content, 0, 0, 0);
    message = g.gtk_label_new("");
    g.gtk_label_set_xalign(message, 0);
    g.gtk_box_pack_start(content, message, 0, 0, 0);
    const actions = g.gtk_box_new(0, 6);
    g.gtk_box_pack_start(content, actions, 0, 0, 0);
    login_button = action(actions, "Đăng nhập bằng trình duyệt", .login);
    logout_button = action(actions, "Đăng xuất", .logout);
    check_button = action(actions, "Kiểm tra lại", .status);
    setup_button = action(actions, "Cấu hình Git HTTPS", .setup);
    g.gtk_widget_set_tooltip_text(setup_button, "Dùng gh làm trình trợ giúp xác thực GitHub HTTPS trong cấu hình Git toàn cục.");
    device = g.gtk_box_new(0, 6);
    g.gtk_box_pack_start(content, device, 0, 0, 0);
    device_code = g.gtk_label_new("");
    g.gtk_widget_set_name(device_code, "github-device-code");
    g.gtk_label_set_selectable(device_code, 1);
    g.gtk_box_pack_start(device, device_code, 0, 0, 0);
    g.gtk_box_pack_start(device, g.gtk_link_button_new("https://github.com/login/device"), 0, 0, 0);
    cancel_button = g.gtk_button_new_with_label("Hủy đăng nhập");
    g.gtk_box_pack_start(content, cancel_button, 0, 0, 0);
    _ = g.g_signal_connect_data(cancel_button, "clicked", @ptrCast(&cancel), 0, null, 0);
    g.gtk_widget_show_all(content);
    g.gtk_widget_hide(device);
    return d;
}

fn action(row: W, title: Z, op: Operation) W {
    const widget = g.gtk_button_new_with_label(title);
    g.gtk_box_pack_start(row, widget, 0, 0, 0);
    _ = g.g_signal_connect_data(widget, "clicked", @ptrCast(&clicked), @backingInt(op), null, 0);
    return widget;
}

fn clicked(_: W, op: usize) callconv(.c) void {
    start(@fromBackingInt(@intCast(op)));
}

fn usesEnvironmentToken() bool {
    return host.env("GH_TOKEN").len != 0 or host.env("GITHUB_TOKEN").len != 0;
}

fn controls() void {
    const idle = process == null;
    g.gtk_widget_set_sensitive(check_button, @intFromBool(idle));
    g.gtk_widget_set_sensitive(login_button, @intFromBool(idle));
    const from_env = usesEnvironmentToken();
    g.gtk_widget_set_sensitive(logout_button, @intFromBool(idle and username[0] != 0 and !from_env));
    g.gtk_widget_set_tooltip_text(logout_button, if (from_env)
        "Để đăng xuất, bỏ GH_TOKEN hoặc GITHUB_TOKEN khỏi môi trường rồi mở lại Git GUI."
    else
        "Đăng xuất tài khoản này khỏi GitHub CLI trên máy.");
    g.gtk_widget_set_sensitive(setup_button, @intFromBool(idle and username[0] != 0));
    g.gtk_widget_set_visible(cancel_button, @intFromBool(!idle and operation == .login and !cancelled));
}

fn cancel(_: W, _: usize) callconv(.c) void {
    cancelled = true;
    shutdown();
    g.gtk_widget_hide(device);
    controls();
}

pub fn shutdown() void {
    if (operation == .login) if (process) |child| g.g_subprocess_force_exit(child);
}

pub fn launch(args: []const Z, merge_stderr: bool) !W {
    var arena = std.heap.ArenaAllocator.init(std.heap.page_allocator);
    defer arena.deinit();
    const a = arena.allocator();
    const executable = try host.locateInPath(a, if (@import("builtin").os.tag == .windows) "gh.exe" else "gh");
    const argv = try a.allocSentinel(?Z, args.len + 1, null);
    argv[0] = executable.ptr;
    for (args, argv[1..]) |arg, *slot| slot.* = arg;
    const stdout_pipe = 1 << 2;
    const stderr_silence = 1 << 5;
    const stderr_merge = 1 << 6;
    const launcher = g.g_subprocess_launcher_new(stdout_pipe | @as(c_int, if (merge_stderr) stderr_merge else stderr_silence));
    defer g.g_object_unref(launcher);
    g.g_subprocess_launcher_set_cwd(launcher, g.g_get_home_dir());
    g.g_subprocess_launcher_setenv(launcher, "GH_PROMPT_DISABLED", "1", 1);
    g.g_subprocess_launcher_setenv(launcher, "GH_NO_UPDATE_NOTIFIER", "1", 1);
    g.g_subprocess_launcher_setenv(launcher, "NO_COLOR", "1", 1);
    g.g_subprocess_launcher_unsetenv(launcher, "CLICOLOR_FORCE");
    g.g_subprocess_launcher_unsetenv(launcher, "GH_DEBUG");
    return g.g_subprocess_launcher_spawnv(launcher, argv.ptr, null) orelse error.LaunchFailed;
}

fn start(op: Operation) void {
    if (process != null) return;
    if (op == .logout and (username[0] == 0 or usesEnvironmentToken())) return;
    if (op == .status) username[0] = 0;
    defer controls();
    const args: []const Z = switch (op) {
        .status => &.{ "api", "--hostname", "github.com", "user", "--jq", ".login" },
        .login => &.{ "auth", "login", "--hostname", "github.com", "--web" },
        .logout => &.{ "auth", "logout", "--hostname", "github.com", "--user", &username },
        .setup => &.{ "auth", "setup-git", "--hostname", "github.com" },
    };
    const child = launch(args, op == .login) catch |err| {
        g.gtk_label_set_text(message, if (err == error.ExecutableNotFound) "Cần cài GitHub CLI (gh) và thêm vào PATH." else "Không thể chạy GitHub CLI (gh).");
        return;
    };
    process = child;
    operation = op;
    cancelled = false;
    g.gtk_label_set_text(message, switch (op) {
        .status => "Đang kiểm tra tài khoản GitHub…",
        .login => "Đang yêu cầu mã đăng nhập GitHub…",
        .logout => "Đang đăng xuất GitHub…",
        .setup => "Đang cấu hình Git cho GitHub HTTPS…",
    });
    const stream = g.g_data_input_stream_new(g.g_subprocess_get_stdout_pipe(child));
    g.g_data_input_stream_read_line_async(stream, 0, null, &readLine, null);
    g.g_object_unref(stream);
}

fn readLine(stream: W, result: W, _: ?*anyopaque) callconv(.c) void {
    var len: usize = 0;
    const line = g.g_data_input_stream_read_line_finish(stream, result, &len, null) orelse {
        g.g_subprocess_wait_check_async(process.?, null, &finished, null);
        return;
    };
    defer g.g_free(@ptrCast(line));
    const value = std.mem.trimEnd(u8, line[0..len], "\r");
    switch (operation) {
        .status => if (value.len > 0 and value.len < username.len) {
            for (value) |ch| {
                if (!std.ascii.isAlphanumeric(ch) and ch != '-') break;
            } else {
                @memcpy(username[0..value.len], value);
                username[value.len] = 0;
            }
        },
        .login => if (!cancelled) if (deviceCode(value)) |code| {
            var terminated: [9:0]u8 = @splat(0);
            @memcpy(terminated[0..9], code);
            g.gtk_label_set_text(device_code, &terminated);
            g.gtk_label_set_text(message, "Sao chép mã, rồi nhập mã trên trang GitHub.");
            g.gtk_widget_set_visible(device, 1);
        },
        .setup, .logout => {},
    }
    g.g_data_input_stream_read_line_async(stream, 0, null, &readLine, null);
}

fn finished(child: W, result: W, _: ?*anyopaque) callconv(.c) void {
    const ok = g.g_subprocess_wait_check_finish(child, result, null) != 0;
    process = null;
    g.g_object_unref(child);
    g.gtk_widget_hide(device);
    g.gtk_label_set_text(device_code, "");
    defer controls();
    switch (operation) {
        .status => {
            if (!ok) username[0] = 0;
            var buf: [160]u8 = undefined;
            const label: [:0]const u8 = if (username[0] != 0)
                std.mem.printSentinel(&buf, "Tài khoản GitHub {s} {s}.", .{
                    std.mem.sliceTo(&username, 0),
                    if (usesEnvironmentToken()) "đang dùng token từ biến môi trường" else "đã đăng nhập",
                }, 0) catch unreachable
            else
                "Chưa xác minh được tài khoản GitHub. Hãy đăng nhập hoặc kiểm tra lại kết nối.";
            g.gtk_label_set_text(message, label.ptr);
        },
        .login => {
            if (ok and !cancelled) {
                if (auth_changed) |update| update();
                return start(.status);
            }
            g.gtk_label_set_text(message, if (cancelled) "Đã hủy đăng nhập." else "Đăng nhập thất bại. Kiểm tra kết nối hoặc chạy gh auth status.");
        },
        .logout => {
            if (ok) {
                username[0] = 0;
                if (auth_changed) |update| update();
            }
            g.gtk_label_set_text(message, if (ok) "Đã đăng xuất khỏi tài khoản GitHub." else "Chưa đăng xuất được. Hãy kiểm tra lại kết nối và thử lại.");
        },
        .setup => g.gtk_label_set_text(message, if (ok) "Đã cấu hình Git cho GitHub HTTPS." else "Không thể cấu hình Git HTTPS. Kiểm tra cấu hình Git toàn cục."),
    }
}

fn deviceCode(line: []const u8) ?*const [9]u8 {
    // shortcut: gh prints the code as text, switch to machine-readable output if gh adds it.
    const manual = "! First copy your one-time code: ";
    const copied = "! One-time code (";
    const candidate = if (std.mem.startsWith(u8, line, manual))
        line[manual.len..]
    else if (std.mem.startsWith(u8, line, copied) and std.mem.endsWith(u8, line, ") copied to clipboard"))
        line[copied.len .. line.len - ") copied to clipboard".len]
    else
        return null;
    if (candidate.len != 9 or candidate[4] != '-') return null;
    for (candidate, 0..) |ch, i| {
        if (i != 4 and !std.ascii.isUpper(ch) and !std.ascii.isDigit(ch)) return null;
    }
    return candidate[0..9];
}

pub fn smokeLogout(parent: W, a: std.mem.Allocator) bool {
    const expected = host.env("GIT_GUI_TEST_GH");
    if (expected.len == 0) return false;
    const executable = host.locateInPath(a, "gh") catch return false;
    if (!std.mem.eql(u8, executable, expected)) return false;
    var smoke = LogoutSmoke{};
    const timer = g.g_timeout_add(10, &LogoutSmoke.step, &smoke);
    open(parent);
    _ = g.g_source_remove(timer);
    return smoke.ok;
}

const LogoutSmoke = struct {
    requested: bool = false,
    ok: bool = false,

    fn step(ptr: ?*anyopaque) callconv(.c) c_int {
        const smoke: *LogoutSmoke = @ptrCast(@alignCast(ptr.?));
        if (process != null) return 1;
        if (!smoke.requested and std.mem.eql(u8, std.mem.sliceTo(&username, 0), "git-gui-smoke") and g.gtk_widget_get_sensitive(logout_button) != 0) {
            smoke.requested = true;
            clicked(logout_button, @backingInt(Operation.logout));
            return 1;
        }
        smoke.ok = smoke.requested and username[0] == 0 and g.gtk_widget_get_sensitive(logout_button) == 0;
        g.gtk_dialog_response(dialog.?, -7);
        return 1;
    }
};

test "only GitHub CLI device codes are displayed" {
    try std.testing.expectEqualStrings("ABCD-1234", deviceCode("! First copy your one-time code: ABCD-1234").?);
    try std.testing.expectEqualStrings("ABCD-1234", deviceCode("! One-time code (ABCD-1234) copied to clipboard").?);
    try std.testing.expect(deviceCode("error: ABCD-1234") == null);
    try std.testing.expect(deviceCode("! First copy your one-time code: ghp_example") == null);
}
