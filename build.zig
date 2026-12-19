const std = @import("std");
pub fn build(b: *std.Build) void {
    const target = b.standardTargetOptions(.{});
    const optimize = b.standardOptimizeOption(.{});
    const root = b.createModule(.{ .root_source_file = b.path("src/main.zig"), .target = target, .optimize = optimize, .link_libc = true });
    root.linkSystemLibrary("gtk+-3.0", .{ .use_pkg_config = .force });
    const options = b.addOptions();
    options.addOption([]const u8, "schema_dirs", b.graph.environ_map.get("GIT_GUI_SCHEMA_DIRS") orelse "");
    root.addOptions("desktop", options);
    const exe = b.addExecutable(.{ .name = "git-gui", .root_module = root });
    b.installArtifact(exe);
    const run = b.addRunArtifact(exe);
    b.step("run", "Start Git GUI").dependOn(&run.step);
    const tests = b.addRunArtifact(b.addTest(.{ .root_module = root }));
    b.step("test", "Run Zig tests").dependOn(&tests.step);
}
