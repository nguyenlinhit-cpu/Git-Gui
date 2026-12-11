{
  description = "Môi trường phát triển cho công cụ GUI git (PHP)";

  # Chọn nixos-24.11 (ổn định, ít bị đổi bất ngờ). Muốn gói mới hơn thì đổi
  # thành "github:NixOS/nixpkgs/nixpkgs-unstable".
  inputs.nixpkgs.url = "github:NixOS/nixpkgs/nixos-24.11";

  outputs = { self, nixpkgs }:
    let
      systems = [ "x86_64-linux" "aarch64-linux" ];
      forAllSystems = f: nixpkgs.lib.genAttrs systems (system: f nixpkgs.legacyPackages.${system});
    in
    {
      devShells = forAllSystems (pkgs: {
        default = pkgs.mkShell {
          packages = [
            pkgs.php83
            pkgs.php83Packages.composer
            pkgs.git
            # Hộp thoại "Open Folder" gốc trên Linux (nút "Chọn thư mục…").
            pkgs.zenity
          ];
        };
      });
    };
}
