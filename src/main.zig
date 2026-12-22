const frontend = @import("frontend/main.zig");
pub const main = frontend.main;

test {
    _ = frontend;
    _ = @import("frontend/profile.zig");
    _ = @import("frontend/github.zig");
}
