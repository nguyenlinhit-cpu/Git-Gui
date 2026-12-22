const std = @import("std");
const S = []const u8;
const Alloc = std.mem.Allocator;
const List = std.ArrayList;
const mem = std.mem;
pub fn eq(x: S, y: S) bool {
    return mem.eql(u8, x, y);
}
pub fn starts(x: S, y: S) bool {
    return mem.startsWith(u8, x, y);
}
pub fn number(s: S) !usize {
    return std.fmt.parseUnsigned(usize, s, 10) catch return error.InvalidNumber;
}
pub fn trim(x: S) S {
    return mem.trim(u8, x, " \t\r\n");
}
const Entry = struct { index: S, worktree: S, path: S, oldPath: ?S, staged: bool, unstaged: bool, untracked: bool, conflicted: bool };
pub const Status = struct { branch: ?S = null, upstream: ?S = null, ahead: usize = 0, behind: usize = 0, staged: []const S = &.{}, unstaged: []const S = &.{}, untracked: []const S = &.{}, conflicted: []const S = &.{}, files: []const Entry = &.{} };
pub fn status(a: Alloc, raw: S) !Status {
    var result: Status = .{};
    var entries: List(Entry) = .empty;
    var groups = [_]List(S){ .empty, .empty, .empty, .empty };
    var it = mem.tokenizeScalar(u8, raw, 0);
    while (it.next()) |line| {
        if (starts(line, "## ")) {
            var branch = line[3..];
            for ([_]S{ "No commits yet on ", "Initial commit on " }) |prefix| {
                if (starts(branch, prefix)) branch = branch[prefix.len..];
            }
            if (mem.find(u8, branch, "...")) |i| {
                const tracking = branch[i + 3 ..];
                const end = mem.find(u8, tracking, " [") orelse tracking.len;
                result.upstream = tracking[0..end];
                var parts = mem.tokenizeAny(u8, tracking[end..], " [],");
                while (parts.next()) |key| {
                    if (eq(key, "gone")) break;
                    const n = try number(parts.next() orelse return error.InvalidStatus);
                    if (eq(key, "ahead")) result.ahead = n else result.behind = n;
                }
                branch = branch[0..i];
            }
            if (!starts(branch, "HEAD ")) result.branch = branch;
            continue;
        }
        if (line.len < 4) return error.InvalidStatus;
        const x = line[0];
        const y = line[1];
        const path = line[3..];
        const old = if (x == 'R' or x == 'C' or y == 'R' or y == 'C') it.next() else null;
        const flags = [_]bool{ x != ' ' and x != '?' and x != '!', y != ' ' and y != '?' and y != '!', eq(line[0..2], "??"), x == 'U' or y == 'U' or eq(line[0..2], "AA") or eq(line[0..2], "DD") };
        for (flags, &groups) |yes, *g| if (yes) {
            try g.append(a, path);
        };
        try entries.append(a, .{ .index = line[0..1], .worktree = line[1..2], .path = path, .oldPath = old, .staged = flags[0], .unstaged = flags[1], .untracked = flags[2], .conflicted = flags[3] });
    }
    result.files = entries.items;
    result.staged = groups[0].items;
    result.unstaged = groups[1].items;
    result.untracked = groups[2].items;
    result.conflicted = groups[3].items;
    return result;
}
const Commit = struct { hash: S, shortHash: S, author: S, email: S, date: S, subject: S, body: S };
pub fn log(a: Alloc, raw: S) ![]const Commit {
    var out: List(Commit) = .empty;
    var it = mem.splitScalar(u8, raw, 0);
    while (it.next()) |hash| {
        if (hash.len == 0) break;
        var fields: [6]S = undefined;
        for (&fields) |*f| f.* = it.next() orelse return error.InvalidLog;
        try out.append(a, .{ .hash = hash, .shortHash = fields[0], .author = fields[1], .email = fields[2], .date = fields[3], .subject = fields[4], .body = trim(fields[5]) });
    }
    return out.items;
}
const Hunk = struct { header: S, oldStart: usize, oldLines: usize, newStart: usize, newLines: usize };
const File = struct { path: S, oldPath: ?S = null, newPath: ?S = null, additions: usize = 0, deletions: usize = 0, hunks: []const Hunk = &.{} };
fn range(s: S) ![2]usize {
    var it = mem.splitScalar(u8, s, ',');
    return .{ try number(it.first()), try number(it.next() orelse "1") };
}
fn filename(s: S) ?S {
    const name = mem.trimEnd(u8, s, "\t");
    if (eq(name, "/dev/null")) return null;
    return if (starts(name, "a/") or starts(name, "b/")) name[2..] else name;
}
pub fn diff(a: Alloc, raw: S) ![]const File {
    var files: List(File) = .empty;
    var hunks: List(Hunk) = .empty;
    var lines = mem.splitScalar(u8, raw, '\n');
    while (lines.next()) |line| {
        if (starts(line, "diff --git ")) {
            hunks = .empty;
            const i = mem.find(u8, line, " b/") orelse 8;
            try files.append(a, .{ .path = line[i + 3 ..] });
            continue;
        }
        const f = files.getLastOrNull() orelse continue;
        var item = f;
        if (starts(line, "@@ -")) {
            var fields = mem.tokenizeScalar(u8, line[4..], ' ');
            const before = try range(fields.next() orelse return error.InvalidDiff);
            const plus = fields.next() orelse return error.InvalidDiff;
            const after = try range(plus[1..]);
            try hunks.append(a, .{ .header = line, .oldStart = before[0], .oldLines = before[1], .newStart = after[0], .newLines = after[1] });
            item.hunks = hunks.items;
        } else if (hunks.items.len == 0) {
            if (starts(line, "--- ")) item.oldPath = filename(line[4..]);
            if (starts(line, "+++ ")) item.newPath = filename(line[4..]);
            item.path = item.newPath orelse item.oldPath orelse item.path;
        } else if (starts(line, "+")) item.additions += 1 else if (starts(line, "-")) item.deletions += 1;
        files.items[files.items.len - 1] = item;
    }
    return files.items;
}
const Blame = struct { hash: S = "", shortHash: S = "", originalLine: usize = 0, finalLine: usize = 0, author: S = "", email: S = "", authorTime: i64 = 0, authorDate: S = "", summary: S = "", content: S = "", boundary: bool = false };
extern "c" fn _gmtime64_s(*[128]u8, *const i64) c_int;
extern "c" fn gmtime_r(*const i64, *[128]u8) ?*anyopaque;
extern "c" fn strftime([*]u8, usize, [*:0]const u8, *const anyopaque) usize;
pub fn blame(a: Alloc, raw: S) ![]const Blame {
    var rows: List(Blame) = .empty;
    var it = mem.splitScalar(u8, raw, '\n');
    var row: Blame = .{};
    while (it.next()) |line| {
        if (line.len == 0) continue;
        if (row.hash.len == 0) {
            var fields = mem.tokenizeScalar(u8, line, ' ');
            row.hash = fields.next() orelse return error.InvalidBlame;
            if (row.hash.len < 7) return error.InvalidBlame;
            row.shortHash = row.hash[0..7];
            row.originalLine = try number(fields.next() orelse return error.InvalidBlame);
            row.finalLine = try number(fields.next() orelse return error.InvalidBlame);
        } else if (line[0] == '\t') {
            row.content = line[1..];
            try rows.append(a, row);
            row = .{};
        } else if (starts(line, "author ")) row.author = line[7..] else if (starts(line, "author-mail ")) row.email = mem.trim(u8, line[12..], "<>") else if (starts(line, "summary ")) row.summary = line[8..] else if (eq(line, "boundary")) row.boundary = true else if (starts(line, "author-time ")) {
            row.authorTime = try std.fmt.parseInt(i64, line[12..], 10);
            var tm: [128]u8 align(16) = undefined;
            const buf = try a.alloc(u8, 40);
            const utc: ?*anyopaque = if (@import("builtin").os.tag == .windows) (if (_gmtime64_s(&tm, &row.authorTime) == 0) &tm else null) else gmtime_r(&row.authorTime, &tm);
            if (utc) |ptr| row.authorDate = buf[0..strftime(buf.ptr, buf.len, "%Y-%m-%dT%H:%M:%S+00:00", ptr)];
        }
    }
    return rows.items;
}
