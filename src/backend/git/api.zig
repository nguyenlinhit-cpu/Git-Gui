const std = @import("std");
const p = @import("parse.zig");
const c = @import("../../common.zig");
const host = @import("../system/host.zig");
const command = @import("command.zig");
const eq = p.eq;
const trim = p.trim;
const S = []const u8;
const Args = std.ArrayList(S);
const Api = @This();
a: std.mem.Allocator,
io: std.Io,
environ: ?*const std.process.Environ.Map = null,
roots: []const S,
cwd: S,
params: c.Json = .null,
message: S = "",

pub fn json(self: *Api, value: anytype) !S {
    return std.json.Stringify.valueAlloc(self.a, value, .{});
}
fn fmt(self: *Api, comptime pattern: S, args: anytype) !S {
    return std.fmt.allocPrint(self.a, pattern, args);
}
fn get(self: *Api, key: S) S {
    return c.str(self.params, key);
}
fn flag(self: *Api, key: S) bool {
    return c.yes(self.params, key);
}
fn fail(self: *Api, message: S) error{Rejected} {
    self.message = message;
    return error.Rejected;
}
fn integer(self: *Api, key: S, default: usize) !usize {
    const s = self.get(key);
    return if (s.len == 0) default else try p.number(s);
}
fn git(self: *Api, args: []const S) !S {
    return command.run(self, args);
}
fn validPath(path: S) !S {
    if (path.len == 0 or path[0] == '/' or std.mem.findScalar(u8, path, 0) != null) return error.InvalidPath;
    var parts = std.mem.splitScalar(u8, path, '/');
    while (parts.next()) |part| if (eq(part, "..") or eq(part, ".git")) return error.InvalidPath;
    return path;
}
fn revision(s: S) !S {
    if (s.len == 0 or s[0] == '-' or std.mem.findScalar(u8, s, 0) != null) return error.InvalidRevision;
    return s;
}
fn hash(s: S) !S {
    if (s.len != 40 and s.len != 64) return error.InvalidCommit;
    for (s) |ch| if (!std.ascii.isHex(ch)) return error.InvalidCommit;
    return s;
}
fn config(self: *Api, key: S, global: bool) !?S {
    const value = trim(self.git(if (global) &.{ "config", "--global", "--get", key } else &.{ "config", "--get", key }) catch |err| {
        if (err != error.GitFailed) return err;
        self.message = "";
        return null;
    });
    return if (value.len == 0) null else value;
}
fn identity(self: *Api, post: bool) !S {
    if (post) {
        const name = trim(self.get("name"));
        const email = trim(self.get("email"));
        for (name) |ch| if (std.ascii.isControl(ch)) return self.fail("Tên không hợp lệ");
        for (email) |ch| if (std.ascii.isControl(ch)) return self.fail("Email không hợp lệ");
        if (name.len == 0 or std.mem.findAny(u8, name, "\n\r<>") != null) return self.fail("Tên không hợp lệ");
        const at = std.mem.findScalar(u8, email, '@') orelse return self.fail("Email không hợp lệ");
        if (at == 0 or at + 1 >= email.len or std.mem.findAny(u8, email, " \t\n\r<>") != null or std.mem.findScalar(u8, email[at + 1 ..], '@') != null) return self.fail("Email không hợp lệ");
        _ = try self.git(&.{ "config", "--global", "user.name", name });
        _ = try self.git(&.{ "config", "--global", "user.email", email });
    }
    const global = post or self.get("cwd").len == 0;
    const name = try self.config("user.name", global);
    const email = try self.config("user.email", global);
    return self.json(.{ .ok = true, .identity = .{ .name = name, .email = email, .configured = name != null and email != null } });
}
fn status(self: *Api) !p.Status {
    return p.status(self.a, try self.git(&.{ "status", "--porcelain=v1", "--branch", "-z", "--untracked-files=all" }));
}
fn initRepo(self: *Api, repo: bool) !S {
    if (repo) return self.fail("Thư mục đã nằm trong một repo.");
    const requested = self.get("initialBranch");
    const branch = if (requested.len == 0) "main" else requested;
    _ = try self.git(&.{ "check-ref-format", "--branch", try revision(branch) });
    _ = try self.git(&.{ "init", "-b", branch });
    const init = .{ .path = self.cwd };
    if (!self.flag("addAll")) return self.json(.{ .ok = true, .init = init });
    _ = self.git(&.{ "add", "-A" }) catch return self.json(.{ .ok = true, .init = init, .add = .{ .@"error" = self.message, .stderr = self.message } });
    return self.json(.{ .ok = true, .init = init, .add = .{ .staged = (try self.status()).staged } });
}
fn clone(self: *Api) !S {
    const source = trim(self.get("source"));
    const destination = self.get("destination");
    if (source.len == 0 or trim(destination).len == 0 or std.mem.findScalar(u8, destination, 0) != null)
        return self.fail("Hãy nhập địa chỉ repo và đường dẫn thư mục đích mới.");
    const path = std.fs.path;
    const target = if (path.isAbsolute(destination)) destination else try path.join(self.a, &.{ self.cwd, destination });
    const name = path.basename(target);
    if (name.len == 0 or eq(name, ".") or eq(name, "..") or std.ascii.eqlIgnoreCase(name, ".git"))
        return self.fail("Tên thư mục đích không hợp lệ.");
    const parent = try host.resolve(self, path.dirname(target) orelse return error.InvalidPath);
    const full = try path.join(self.a, &.{ parent, name });
    if (try host.exists(self, full)) return self.fail("Thư mục đích đã tồn tại. Hãy chọn đường dẫn mới.");
    var clone_api = self.*;
    clone_api.cwd = parent;
    _ = command.runWithTimeout(&clone_api, &.{ "clone", "--", source, full }, "300") catch |err| {
        self.message = clone_api.message;
        return err;
    };
    self.cwd = try host.resolve(self, full);
    return "{\"ok\":true}";
}
fn add(self: *Api) !S {
    var args: Args = .empty;
    try args.append(self.a, "add");
    const all = self.flag("all");
    const update = self.flag("update");
    const paths = c.array(self.params, "paths");
    if (all or update) try args.append(self.a, if (all) "-A" else "-u") else if (paths.len == 0) return self.fail("Hãy chọn tệp để add.");
    try args.append(self.a, "--");
    for (paths) |v| try args.append(self.a, if (v == .string) try validPath(v.string) else return error.InvalidPath);
    const output = try self.git(args.items);
    return self.json(.{ .ok = true, .add = .{ .ok = true, .mode = @as(S, if (all) "all" else if (update) "update" else "paths"), .paths = paths, .output = trim(output) } });
}
fn commit(self: *Api) !S {
    const message = trim(self.get("message"));
    if (message.len == 0) return self.fail("Nội dung commit không được để trống.");
    const missing_name = try self.config("user.name", false) == null;
    const missing_email = try self.config("user.email", false) == null;
    if (missing_name or missing_email) return self.fail(if (missing_name and missing_email) "Chưa cấu hình user.name và user.email" else if (missing_name) "Chưa cấu hình user.name" else "Chưa cấu hình user.email");
    var args: Args = .empty;
    try args.appendSlice(self.a, &.{ "commit", "-m", message });
    if (self.flag("amend")) try args.append(self.a, "--amend");
    if (self.flag("allowEmpty")) try args.append(self.a, "--allow-empty");
    if (self.flag("all")) try args.append(self.a, "--all");
    const output = self.git(args.items) catch |err| {
        if (std.mem.find(u8, self.message, "nothing to commit") != null or std.mem.find(u8, self.message, "no changes added") != null) return self.fail("Không có gì để commit");
        return err;
    };
    return self.json(.{ .ok = true, .commit = .{ .hash = trim(try self.git(&.{ "rev-parse", "HEAD" })), .shortHash = trim(try self.git(&.{ "rev-parse", "--short", "HEAD" })), .output = trim(output) } });
}
fn history(self: *Api, route: S) !S {
    const a = self.a;
    var args: Args = .empty;
    const rev = self.get("revision");
    const path = self.get("path");
    const log = eq(route, "log");
    if (log) {
        if (rev.len == 0) {
            _ = self.git(&.{ "rev-parse", "--verify", "HEAD" }) catch |err| {
                if (err != error.GitFailed) return err;
                return "{\"ok\":true,\"commits\":[]}";
            };
        }
        const limit = std.math.clamp(try self.integer("limit", 20), 1, 1000);
        try args.appendSlice(a, &.{ "log", "-z", "--format=%H%x00%h%x00%an%x00%ae%x00%aI%x00%s%x00%b", try self.fmt("--max-count={d}", .{limit}), try self.fmt("--skip={d}", .{try self.integer("skip", 0)}) });
        if (rev.len > 0) try args.append(a, try revision(rev));
    } else if (eq(route, "blame")) {
        const file = self.get("file");
        if (file.len == 0) return self.fail("Thiếu tham số file.");
        try args.appendSlice(a, &.{ "blame", "--line-porcelain" });
        const start = try self.integer("lineStart", 1);
        const end = try self.integer("lineEnd", start);
        if (start < 1 or end < start) return error.InvalidRange;
        if (self.get("lineStart").len != 0 or self.get("lineEnd").len != 0) try args.appendSlice(a, &.{ "-L", try self.fmt("{d},{d}", .{ start, end }) });
        if (rev.len > 0) try args.append(a, try revision(rev));
        try args.appendSlice(a, &.{ "--", try validPath(file) });
        return self.json(.{ .ok = true, .lines = try p.blame(a, try self.git(args.items)) });
    } else {
        const mode = self.get("mode");
        const single = eq(mode, "commit");
        if (single) try args.appendSlice(a, &.{ "show", "--format=", "--root", "--diff-merges=first-parent", "--no-notes" }) else try args.append(a, "diff");
        try args.appendSlice(a, &.{ "--no-color", "--no-ext-diff", "--no-textconv", "--unified=3", "--src-prefix=a/", "--dst-prefix=b/" });
        if (single) {
            try args.append(a, try self.fmt("{s}^{{commit}}", .{try hash(self.get("to"))}));
        } else if (eq(mode, "commits")) {
            try args.appendSlice(a, &.{ try revision(self.get("from")), try revision(self.get("to")) });
        } else if (eq(mode, "staged")) {
            try args.append(a, "--cached");
        } else if (mode.len != 0 and !eq(mode, "worktree")) return error.InvalidMode;
    }
    try args.append(a, "--");
    if (path.len != 0) try args.append(a, try validPath(path));
    const raw = try self.git(args.items);
    if (log) return self.json(.{ .ok = true, .commits = try p.log(a, raw) });
    return self.json(.{ .ok = true, .diff = .{ .raw = raw, .files = try p.diff(a, raw) } });
}
fn pathSet(self: *Api, raw: S) !std.StringHashMapUnmanaged(void) {
    var set: std.StringHashMapUnmanaged(void) = .empty;
    var it = std.mem.tokenizeScalar(u8, raw, 0);
    while (it.next()) |path| try set.put(self.a, path, {});
    return set;
}
fn restore(self: *Api) !S {
    const id = try hash(self.get("hash"));
    if (!eq(trim(try self.git(&.{ "cat-file", "-t", id })), "commit")) return error.InvalidCommit;
    const one = eq(self.get("scope"), "file");
    const scope = if (one) try validPath(self.get("file")) else if (eq(self.get("scope"), "repo")) "." else return error.InvalidScope;
    const tracked = try self.pathSet(try self.git(&.{ "ls-files", "-z" }));
    if (one and !tracked.contains(scope)) return self.fail("Hãy chọn tệp được Git theo dõi.");
    if ((try self.git(&.{ "status", "--porcelain", "-z", "--untracked-files=no", "--", scope })).len != 0) return self.fail("Hãy commit hoặc stash thay đổi trước khi khôi phục.");
    const targets = try self.pathSet(try self.git(&.{ "ls-tree", "-rz", "--name-only", id, "--", scope }));
    if (one and (targets.count() != 1 or !targets.contains(scope))) return self.fail("Tệp không tồn tại ở commit này.");
    var it = targets.keyIterator();
    while (it.next()) |key| {
        const file = try validPath(key.*);
        try host.checkTarget(self, file, tracked.contains(file));
    }
    _ = try self.git(&.{ "restore", try self.fmt("--source={s}", .{id}), "--staged", "--worktree", "--", scope });
    return "{\"ok\":true}";
}
pub fn run(self: *Api, route: S, post: bool) !S {
    if (self.get("cwd").len != 0) self.cwd = try host.resolve(self, self.get("cwd"));
    if (eq(route, "identity")) return self.identity(post);
    if (eq(route, "clone")) return self.clone();
    const root = std.mem.trimEnd(u8, self.git(&.{ "rev-parse", "--show-toplevel" }) catch |err| blk: {
        if (err != error.GitFailed) return err;
        self.message = "";
        break :blk "";
    }, "\n\r");
    const repo = root.len > 0;
    if (repo and !eq(root, self.cwd)) {
        if (eq(route, "check")) self.cwd = try host.resolve(self, root) else return self.fail("Hãy chọn thư mục gốc của repo.");
    }
    if (eq(route, "check")) return self.json(.{ .ok = true, .cwd = self.cwd, .isRepository = repo, .allowedRoots = self.roots, .gitPath = try command.gitPath(self), .version = trim(try self.git(&.{"--version"})) });
    if (eq(route, "init")) return self.initRepo(repo);
    if (!repo) return self.fail("Thư mục chưa phải repo Git.");
    if (eq(route, "status")) return self.json(.{ .ok = true, .status = try self.status() });
    if (eq(route, "add")) return self.add();
    if (eq(route, "commit")) return self.commit();
    if (eq(route, "fetch") or eq(route, "pull") or eq(route, "push")) {
        const args: []const S = if (eq(route, "pull"))
            &.{ "pull", "--ff-only", "--no-rebase" }
        else if (eq(route, "push"))
            &.{ "-c", "push.autoSetupRemote=true", "push" }
        else if ((try self.git(&.{"remote"})).len > 0)
            &.{"fetch"}
        else
            return self.fail("Repo chưa có remote để fetch.");
        _ = try command.runWithTimeout(self, args, "300");
        return "{\"ok\":true}";
    }
    if (eq(route, "restore")) return self.restore();
    if (eq(route, "explorer")) return host.explorer(self, try self.git(&.{ "ls-files", "-z", "--cached", "--others", "--exclude-standard", "--deduplicate" }), self.get("file"));
    return self.history(route);
}
