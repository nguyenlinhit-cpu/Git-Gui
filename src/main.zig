const frontend = @import("frontend/main.zig");
pub const main = frontend.main;

test {
    _ = frontend;
}
