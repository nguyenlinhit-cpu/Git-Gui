const std = @import("std");
const Api = @import("api.zig");
const host = @import("../system/host.zig");
const p = @import("parse.zig");
const S = []const u8;
const windows = @import("builtin").os.tag == .windows;

pub fn gitPath(api: *Api) !S {
    const bundled = host.env("GIT_GUI_GIT");
    if (bundled.len > 0) return bundled;
    return host.locate(api.a, if (windows) "git.exe" else "git");
}
pub fn run(api: *Api, args: []const S) !S {
    return runWithTimeout(api, args, "30");
}
pub fn runWithTimeout(api: *Api, args: []const S, seconds: S) !S {
    var argv: std.ArrayList(S) = .empty;
    if (!windows) try argv.appendSlice(api.a, &.{ try host.locate(api.a, "timeout"), "-k", "2", seconds, try host.locate(api.a, "env"), "LC_ALL=C", "GIT_TERMINAL_PROMPT=0" });
    try argv.appendSlice(api.a, &.{ try gitPath(api), "-C", api.cwd, "--literal-pathspecs", "-c", "core.quotePath=false", "-c", "color.ui=false" });
    for (args) |arg| {
        if (std.mem.findScalar(u8, arg, 0) != null) return error.InvalidArgument;
        try argv.append(api.a, arg);
    }
    const result = try std.process.run(api.a, api.io, .{ .argv = argv.items, .environ_map = api.environ, .stdout_limit = .limited(32 * 1024 * 1024), .stderr_limit = .limited(1024 * 1024) });
    if (result.term != .exited or result.term.exited != 0) {
        const message = p.trim(if (result.stderr.len > 0) result.stderr else result.stdout);
        api.message = if (!windows and result.term == .exited and result.term.exited == 124)
            "Thao tác Git đã hết thời gian chờ."
        else if (message.len == 0 or !std.unicode.utf8ValidateSlice(message))
            "Git không thực hiện được thao tác."
        else
            message;
        return error.GitFailed;
    }
    if (!std.unicode.utf8ValidateSlice(result.stdout)) return error.InvalidUtf8;
    return result.stdout;
}
