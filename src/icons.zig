const std = @import("std");
const g = @import("gtk.zig");
pub fn image(comptime key: []const u8) g.W {
    const png = @embedFile("icons/" ++ key ++ ".png");
    const stream = g.g_memory_input_stream_new_from_data(png.ptr, png.len, null);
    defer g.g_object_unref(stream);
    const pix = g.gdk_pixbuf_new_from_stream(stream, null, null) orelse return g.gtk_label_new("◇");
    defer g.g_object_unref(pix);
    return g.gtk_image_new_from_pixbuf(pix);
}
pub fn file(name: []const u8) g.Z {
    const ext = if (std.mem.findScalarLast(u8, name, '.')) |pos| name[pos + 1 ..] else name;
    if (std.ascii.eqlIgnoreCase(ext, "php")) return "<span foreground=\"#a5aaf3\">php</span>";
    if (std.ascii.eqlIgnoreCase(ext, "js")) return "<span foreground=\"#e6c752\">JS</span>";
    if (std.ascii.eqlIgnoreCase(ext, "ts")) return "<span foreground=\"#489cdf\">TS</span>";
    if (std.ascii.eqlIgnoreCase(ext, "css")) return "<span foreground=\"#56a8ed\">#</span>";
    if (std.ascii.eqlIgnoreCase(ext, "html")) return "<span foreground=\"#ee8454\">&lt;&gt;</span>";
    if (std.ascii.eqlIgnoreCase(ext, "json")) return "<span foreground=\"#e8c568\">{}</span>";
    if (std.ascii.eqlIgnoreCase(ext, "md")) return "<span foreground=\"#55b5ce\">↓</span>";
    if (std.ascii.eqlIgnoreCase(ext, "sh")) return "<span foreground=\"#92c75d\">$</span>";
    if (std.ascii.eqlIgnoreCase(ext, "nix")) return "<span foreground=\"#7daae5\">❄</span>";
    if (std.ascii.eqlIgnoreCase(ext, "xml")) return "<span foreground=\"#b6cc69\">&lt;&gt;</span>";
    if (std.ascii.eqlIgnoreCase(ext, "yaml")) return "<span foreground=\"#cf8fe1\">≡</span>";
    if (std.ascii.eqlIgnoreCase(ext, "yml")) return "<span foreground=\"#cf8fe1\">≡</span>";
    if (std.ascii.eqlIgnoreCase(ext, "lock")) return "<span foreground=\"#aaaaaa\">≡</span>";
    if (std.ascii.eqlIgnoreCase(ext, "dockerfile")) return "<span foreground=\"#50acdf\">▦</span>";
    if (std.ascii.eqlIgnoreCase(ext, "license")) return "<span foreground=\"#ddc461\">⚿</span>";
    if (std.ascii.eqlIgnoreCase(ext, "gitignore")) return "<span foreground=\"#eb7856\">◆</span>";
    if (std.ascii.eqlIgnoreCase(ext, "dockerignore")) return "<span foreground=\"#50acdf\">▦</span>";
    if (std.ascii.eqlIgnoreCase(ext, "py")) return "<span foreground=\"#64b2ff\">Py</span>";
    if (std.ascii.eqlIgnoreCase(ext, "svg")) return "<span foreground=\"#e6ad53\">◈</span>";
    if (std.ascii.eqlIgnoreCase(ext, "png")) return "<span foreground=\"#bd8ddd\">▧</span>";
    if (std.ascii.eqlIgnoreCase(ext, "jpg")) return "<span foreground=\"#bd8ddd\">▧</span>";
    if (std.ascii.eqlIgnoreCase(ext, "zig")) return "<span foreground=\"#f7a941\">Z</span>";
    if (std.ascii.eqlIgnoreCase(ext, "zon")) return "<span foreground=\"#f7a941\">Z</span>";
    if (std.ascii.eqlIgnoreCase(ext, "rs")) return "<span foreground=\"#e6986d\">Rs</span>";
    if (std.ascii.eqlIgnoreCase(ext, "toml")) return "<span foreground=\"#e6986d\">≡</span>";
    return "≡";
}
