{
  description = "Git GUI – Zig 0.17.1";
  inputs.nixpkgs.url = "github:Nixos/nixpkgs/nixos-26.11";
  outputs = { nixpkgs, ... }:
    let
      each = f: nixpkgs.lib.genAttrs [ "x86_64-linux" "aarch64-linux" ] (system:
        let
          pkgs = nixpkgs.legacyPackages.${system};
          zig = pkgs.zig_0_17;
          common = {
            nativeBuildInputs = [ zig pkgs.pkg-config ];
            buildInputs = [ pkgs.gtk3 ];
            GIT_GUI_SCHEMA_DIRS = pkgs.lib.concatMapStringsSep ":"
              (pkg: "${pkg}/share/gsettings-schemas/${pkg.name}")
              [ pkgs.gtk3 pkgs.gsettings-desktop-schemas ];
          };
        in assert zig.version == "0.17.1"; { default = f pkgs common; });
    in {
      devShells = each (pkgs: common: pkgs.mkShell (common // {
        packages = [ pkgs.git pkgs.coreutils pkgs.gh ];
      }));
      packages = each (pkgs: common: pkgs.stdenv.mkDerivation (common // {
        pname = "git-gui";
        version = "1.0.0";
        src = pkgs.lib.fileset.toSource {
          root = ./.;
          fileset = pkgs.lib.fileset.unions [ ./build.zig ./src ./LICENSE ];
        };
        nativeBuildInputs = common.nativeBuildInputs ++ [ pkgs.makeWrapper pkgs.git ];
        buildPhase = ''
          export ZIG_GLOBAL_CACHE_DIR=$TMPDIR/zig
          zig build -Doptimize=ReleaseSafe -j$NIX_BUILD_CORES
          zig build test
        '';
        installPhase = ''
          install -Dm755 zig-out/bin/git-gui $out/bin/git-gui
          wrapProgram $out/bin/git-gui --prefix PATH : ${pkgs.lib.makeBinPath [ pkgs.git pkgs.coreutils pkgs.gh ]}
          install -Dm644 LICENSE $out/share/doc/git-gui/LICENSE
        '';
        meta.mainProgram = "git-gui";
      }));
    };
}
