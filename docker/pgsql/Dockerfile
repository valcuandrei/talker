FROM postgres:18-alpine AS pgvector-builder

ARG PGVECTOR_VERSION=v0.8.2

RUN apk add --no-cache git build-base clang19 llvm19-dev

WORKDIR /tmp

RUN git clone --branch "${PGVECTOR_VERSION}" --depth 1 https://github.com/pgvector/pgvector.git \
    && cd pgvector \
    && make \
    && make install

FROM postgres:18-alpine

COPY --from=pgvector-builder /usr/local/lib/postgresql/vector.so /usr/local/lib/postgresql/vector.so
COPY --from=pgvector-builder /usr/local/lib/postgresql/bitcode/vector /usr/local/lib/postgresql/bitcode/vector
COPY --from=pgvector-builder /usr/local/lib/postgresql/bitcode/vector.index.bc /usr/local/lib/postgresql/bitcode/vector.index.bc
COPY --from=pgvector-builder /usr/local/share/postgresql/extension/vector* /usr/local/share/postgresql/extension/
