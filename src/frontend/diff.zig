const std = @import("std");
const g = @import("gtk.zig");
const S = []const u8;
const W = g.W;
const Z = g.Z;

fn diffLine(buffer: W, line: S, tag: Z) void {
    var iter: [128]u8 align(16) = undefined;
    g.gtk_text_buffer_get_end_iter(buffer, &iter);
    g.gtk_text_buffer_insert_with_tags_by_name(buffer, &iter, line.ptr, @intCast(line.len), tag, @as(?Z, null));
}
pub fn splitDiff(a: std.mem.Allocator, view: W, second: W, raw: S) !void {
    text(view, "");
    text(second, "");
    if (raw.len == 0) {
        text(view, "Không có thay đổi.");
        return;
    }
    var lines = std.mem.splitScalar(u8, raw, '\n');
    var delta: isize = 0;
    var in_hunk = false;
    while (lines.next()) |line| {
        if (in_hunk and std.mem.startsWith(u8, line, "-")) {
            diffLine(view, try std.fmt.allocPrint(a, "{s}\n", .{line}), "minus");
            delta += 1;
            continue;
        }
        if (in_hunk and std.mem.startsWith(u8, line, "+")) {
            diffLine(second, try std.fmt.allocPrint(a, "{s}\n", .{line}), "plus");
            delta -= 1;
            continue;
        }
        while (delta > 0) : (delta -= 1) diffLine(second, "\n", "normal");
        while (delta < 0) : (delta += 1) diffLine(view, "\n", "normal");
        if (std.mem.startsWith(u8, line, "diff --git ")) in_hunk = false;
        if (std.mem.startsWith(u8, line, "@@ ")) in_hunk = true;
        const row_text = try std.fmt.allocPrint(a, "{s}\n", .{line});
        for ([_]W{ view, second }) |w| diffLine(w, row_text, if (!in_hunk or std.mem.startsWith(u8, line, "@@ ")) "header" else "normal");
    }
}
pub fn text(buffer: W, s: S) void {
    g.gtk_text_buffer_set_text(buffer, s.ptr, @intCast(s.len));
}
fn keyword(word: S) bool {
    inline for (.{ "if", "else", "for", "while", "do", "switch", "case", "return", "break", "continue", "try", "catch", "defer", "const", "let", "var", "fn", "function", "class", "struct", "enum", "pub", "import", "export", "from", "as", "async", "await", "throw", "new", "this", "self", "null", "undefined", "true", "false", "void", "int", "bool", "string", "def", "elif", "in", "not", "and", "or", "with", "yield", "match", "pub", "use", "impl", "mut", "fn" }) |item| {
        if (std.mem.eql(u8, word, item)) return true;
    }
    return false;
}
pub fn syntax(a: std.mem.Allocator, buffer: W, source: S, file: S) !void {
    const ext = if (std.mem.findScalarLast(u8, file, '.')) |dot| file[dot + 1 ..] else "";
    const hash_comments = std.mem.eql(u8, ext, "py") or std.mem.eql(u8, ext, "sh") or std.mem.eql(u8, ext, "nix") or std.mem.eql(u8, ext, "yaml") or std.mem.eql(u8, ext, "yml");
    const Token = struct { offset: usize, length: usize, tag: Z };
    var output: std.ArrayList(u8) = .empty;
    var tokens: std.ArrayList(Token) = .empty;
    var lines = std.mem.splitScalar(u8, source, '\n');
    var line_no: usize = 1;
    var char_offset: usize = 0;
    var block_comment = false;
    while (lines.next()) |line| : (line_no += 1) {
        const prefix = try std.fmt.allocPrint(a, "{d:5}   ", .{line_no});
        try output.appendSlice(a, prefix);
        var pos: usize = 0;
        while (pos < line.len) {
            const token_start = pos;
            var tag: ?Z = null;
            if (block_comment) {
                if (std.mem.indexOfPos(u8, line, pos, "*/")) |end| {
                    pos = end + 2;
                    block_comment = false;
                } else {
                    pos = line.len;
                }
                tag = "syntax-comment";
            } else if ((pos + 1 < line.len and line[pos] == '/' and (line[pos + 1] == '/' or line[pos + 1] == '*')) or (hash_comments and line[pos] == '#')) {
                if (line[pos] == '/' and line[pos + 1] == '*') {
                    if (std.mem.indexOfPos(u8, line, pos + 2, "*/")) |end| {
                        pos = end + 2;
                    } else {
                        pos = line.len;
                        block_comment = true;
                    }
                } else pos = line.len;
                tag = "syntax-comment";
            } else if (line[pos] == '"' or line[pos] == '\'') {
                const quote = line[pos];
                pos += 1;
                while (pos < line.len) : (pos += 1) {
                    if (line[pos] == '\\' and pos + 1 < line.len) {
                        pos += 1;
                    } else if (line[pos] == quote) {
                        pos += 1;
                        break;
                    }
                }
                tag = "syntax-string";
            } else if (std.ascii.isAlphabetic(line[pos]) or line[pos] == '_') {
                pos += 1;
                while (pos < line.len and (std.ascii.isAlphanumeric(line[pos]) or line[pos] == '_')) : (pos += 1) {}
                if (keyword(line[token_start..pos])) tag = "syntax-keyword";
            } else if (std.ascii.isDigit(line[pos])) {
                pos += 1;
                while (pos < line.len and (std.ascii.isAlphanumeric(line[pos]) or line[pos] == '.' or line[pos] == '_')) : (pos += 1) {}
                tag = "syntax-number";
            } else pos += 1;
            if (tag) |name_tag| {
                const before = (try std.unicode.utf8CountCodepoints(prefix)) + (try std.unicode.utf8CountCodepoints(line[0..token_start]));
                const length = try std.unicode.utf8CountCodepoints(line[token_start..pos]);
                try tokens.append(a, .{ .offset = char_offset + before, .length = length, .tag = name_tag });
            }
        }
        try output.appendSlice(a, line);
        try output.append(a, '\n');
        char_offset += (try std.unicode.utf8CountCodepoints(prefix)) + (try std.unicode.utf8CountCodepoints(line)) + 1;
    }
    g.gtk_text_buffer_set_text(buffer, output.items.ptr, @intCast(output.items.len));
    for (tokens.items) |token| {
        var begin: g.Iter = undefined;
        var end: g.Iter = undefined;
        g.gtk_text_buffer_get_iter_at_offset(buffer, &begin, @intCast(token.offset));
        g.gtk_text_buffer_get_iter_at_offset(buffer, &end, @intCast(token.offset + token.length));
        g.gtk_text_buffer_apply_tag_by_name(buffer, token.tag, &begin, &end);
    }
}
