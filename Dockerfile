FROM debian:bookworm-slim AS build
ARG TARGETARCH
RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates curl git libgtk-3-dev pkg-config xauth xvfb xz-utils \
    && rm -rf /var/lib/apt/lists/*
RUN set -eu; \
    case "$TARGETARCH" in \
      amd64) arch=x86_64; checksum=3581863e3cbcfd0fce0efc682ce7e9e93da96668a977791d356a26d2a7e9b17a ;; \
      arm64) arch=aarch64; checksum=a1546d5646eb184437918d6635ca6b762a0e889eac09cef720ee7a1ed3fe7795 ;; \
      *) echo "Unsupported architecture: $TARGETARCH" >&2; exit 1 ;; \
    esac; \
    curl -fsSL --retry 3 "https://ziglang.org/download/0.17.1/zig-$arch-linux-0.17.1.tar.xz" -o /tmp/zig.tar.xz; \
    echo "$checksum  /tmp/zig.tar.xz" | sha256sum -c -; \
    mkdir /opt/zig; \
    tar -xJf /tmp/zig.tar.xz --strip-components=1 -C /opt/zig; \
    rm /tmp/zig.tar.xz
ENV PATH="/opt/zig:${PATH}"
WORKDIR /build
COPY build.zig ./
COPY src/ src/
RUN zig build test && zig build -Doptimize=ReleaseSafe
COPY tests/native.sh tests/native.sh
RUN xvfb-run -a bash tests/native.sh

FROM debian:bookworm-slim
RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates gh git libgtk-3-0 openssh-client \
    && rm -rf /var/lib/apt/lists/*
COPY --from=build /build/zig-out/bin/git-gui /usr/local/bin/git-gui
COPY LICENSE /usr/share/doc/git-gui/copyright
ENV HOME=/config GSETTINGS_BACKEND=keyfile
WORKDIR /repo
ENTRYPOINT ["/usr/local/bin/git-gui"]
