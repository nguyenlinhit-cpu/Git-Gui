const std = @import("std");
const Api = @import("api.zig");
const p = @import("parse.zig");
const S = []const u8;
const Dir = std.Io.Dir;
const windows = @import("builtin").os.tag == .windows;
extern fn g_getenv([*:0]const u8) ?[*:0]const u8;
extern fn g_find_program_in_path([*:0]const u8) ?[*:0]u8;
extern fn g_free(*anyopaque) void;
extern "c" fn getenv([*:0]const u8) ?[*:0]const u8;
extern "c" fn access([*:0]const u8, c_int) c_int;
pub fn env(key: [:0]const u8) S {
    return std.mem.span((if (windows) g_getenv(key.ptr) else getenv(key.ptr)) orelse return "");
}
fn canonical(a: std.mem.Allocator, io: std.Io, path: S) !S {
    if (std.mem.findScalar(u8, path, 0) != null) return error.InvalidPath;
    const resolved = try Dir.cwd().realPathFileAlloc(io, path, a);
    if (windows) std.mem.replaceScalar(u8, resolved, '\\', '/');
    return resolved;
}
fn join(api: *Api, dir: S, name: S) !S {
    return std.fmt.allocPrint(api.a, "{s}/{s}", .{ std.mem.trimEnd(u8, dir, "/"), name });
}
pub fn setup(a: std.mem.Allocator, io: std.Io) !Api {
    var roots: std.ArrayList(S) = .empty;
    const cwd = try canonical(a, io, ".");
    const sep: u8 = if (windows) ';' else ':';
    const all = try std.fmt.allocPrint(a, "{s}{c}{s}{c}{s}", .{ cwd, sep, env(if (windows) "USERPROFILE" else "HOME"), sep, env("GIT_GUI_ALLOWED_ROOTS") });
    var it = std.mem.tokenizeScalar(u8, all, sep);
    outer: while (it.next()) |path| {
        const dir = canonical(a, io, path) catch continue;
        for (roots.items) |r| if (p.eq(r, dir)) continue :outer;
        try roots.append(a, dir);
    }
    return .{ .a = a, .io = io, .roots = roots.items, .cwd = cwd };
}
pub fn inside(path: S, root: S) bool {
    return p.eq(path, root) or (p.starts(path, root) and (root[root.len - 1] == '/' or path[root.len] == '/'));
}
pub fn resolve(api: *Api, path: S) !S {
    const dir = try canonical(api.a, api.io, path);
    for (api.roots) |root| if (inside(dir, root)) {
        var handle = try Dir.openDirAbsolute(api.io, dir, .{});
        handle.close(api.io);
        return dir;
    };
    api.message = "Thư mục nằm ngoài danh sách được phép.";
    return error.Forbidden;
}
fn locate(api: *Api, name: S) !S {
    var paths = std.mem.tokenizeScalar(u8, env("PATH"), ':');
    while (paths.next()) |dir| {
        if (dir[0] != '/') continue;
        const path = try join(api, dir, name);
        if (access(try api.a.dupeSentinel(u8, path, 0), 1) == 0) return path;
    }
    return error.ExecutableNotFound;
}
pub fn gitPath(api: *Api) !S {
    const bundled = env("GIT_GUI_GIT");
    if (bundled.len > 0) return bundled;
    if (windows) {
        const ptr = g_find_program_in_path("git.exe") orelse return error.ExecutableNotFound;
        defer g_free(@ptrCast(ptr));
        return api.a.dupe(u8, std.mem.span(ptr));
    }
    return locate(api, "git");
}
pub fn git(api: *Api, args: []const S) !S {
    var argv: std.ArrayList(S) = .empty;
    if (!windows) try argv.appendSlice(api.a, &.{ try locate(api, "timeout"), "-k", "2", "30", try locate(api, "env"), "LC_ALL=C", "GIT_TERMINAL_PROMPT=0" });
    try argv.appendSlice(api.a, &.{ try gitPath(api), "-C", api.cwd, "--literal-pathspecs", "-c", "core.quotePath=false", "-c", "color.ui=false" });
    for (args) |arg| {
        if (std.mem.findScalar(u8, arg, 0) != null) return error.InvalidArgument;
        try argv.append(api.a, arg);
    }
    const result = try std.process.run(api.a, api.io, .{ .argv = argv.items, .environ_map = api.environ, .stdout_limit = .limited(32 * 1024 * 1024), .stderr_limit = .limited(1024 * 1024) });
    if (result.term != .exited or result.term.exited != 0) {
        const message = p.trim(if (result.stderr.len > 0) result.stderr else result.stdout);
        api.message = if (message.len == 0 or !std.unicode.utf8ValidateSlice(message)) "Git không thực hiện được thao tác." else message;
        return error.GitFailed;
    }
    if (!std.unicode.utf8ValidateSlice(result.stdout)) return error.InvalidUtf8;
    return result.stdout;
}
pub fn explorer(api: *Api, raw: S, requested: S) !S {
    var files: std.ArrayList(S) = .empty;
    var it = std.mem.tokenizeScalar(u8, raw, 0);
    while (it.next()) |path| {
        if (requested.len > 0 and !p.eq(requested, path)) continue;
        const full = try join(api, api.cwd, path);
        if (!p.eq(canonical(api.a, api.io, full) catch continue, full)) continue;
        const stat = Dir.cwd().statFile(api.io, full, .{ .follow_symlinks = false }) catch continue;
        if (stat.kind != .file) continue;
        if (requested.len == 0) {
            try files.append(api.a, path);
            continue;
        }
        const code = try Dir.cwd().readFileAlloc(api.io, full, api.a, .limited(524289));
        if (code.len > 524288 or std.mem.findScalar(u8, code, 0) != null or !std.unicode.utf8ValidateSlice(code)) return error.InvalidText;
        return api.json(.{ .ok = true, .code = code });
    }
    if (requested.len != 0) return error.InvalidPath;
    return api.json(.{ .ok = true, .files = files.items });
}
pub fn checkTarget(api: *Api, path: S, tracked: bool) !void {
    var parts = std.mem.splitScalar(u8, path, '/');
    var current = api.cwd;
    while (parts.next()) |part| {
        current = try join(api, current, part);
        const last = parts.peek() == null;
        if (last and tracked) continue;
        const stat = Dir.cwd().statFile(api.io, current, .{ .follow_symlinks = false }) catch |err| switch (err) {
            error.FileNotFound => continue,
            else => return err,
        };
        if (stat.kind != .directory or last) {
            api.message = "Không thể ghi đè đường dẫn có sẵn.";
            return error.UntrackedCollision;
        }
    }
}
