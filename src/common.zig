const std = @import("std");
const S = []const u8;
pub const Json = std.json.Value;
pub fn field(v: Json, key: S) Json {
    return if (v == .object) v.object.get(key) orelse .null else .null;
}
pub fn str(v: Json, key: S) S {
    const val = field(v, key);
    return if (val == .string) val.string else "";
}
pub fn yes(v: Json, key: S) bool {
    const val = field(v, key);
    return val == .bool and val.bool;
}
pub fn array(v: Json, key: S) []const Json {
    const val = field(v, key);
    return if (val == .array) val.array.items else &.{};
}
