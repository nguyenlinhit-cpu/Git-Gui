{
  description = "Môi trường phát triển cho công cụ GUI git (PHP)";

  inputs.nixpkgs.url = "github:Nixos/nixpkgs/nixos-26.11";

  outputs = { self, nixpkgs }:
    let
      systems = [ "x86_64-linux" "aarch64-linux" ];
      forAllSystems = f: nixpkgs.lib.genAttrs systems (system: f nixpkgs.legacyPackages.${system});
    in
    {
      devShells = forAllSystems (pkgs: {
        default = pkgs.mkShell {
          nativeBuildInputs = [ pkgs.wrapGAppsHook3 ];
          packages = [
            pkgs.php83
            pkgs.php83Packages.composer
            pkgs.cargo
            pkgs.rustc
            pkgs.pkg-config
            pkgs.gtk3
            pkgs.webkitgtk_4_1
            pkgs.glib-networking
            pkgs.git
            pkgs.zenity
          ];
          shellHook = ''
            export PHP_EXECUTABLE="${pkgs.php83.unwrapped}/bin/php"
          '';
        };
      });
    };
}
