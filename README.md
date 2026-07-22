# enricodias/ftp-server

A pure PHP FTP server for non-filesystem backends with multi-node cluster support.

This package implements the FTP protocol and passive-mode data transfer. It does not implement storage or authentication itself: the consumer provides those by implementing a small set of interfaces, so the same server can expose an FTP interface over anything (a database-backed virtual filesystem, cloud storage, etc), not just the local disk.

> **Status:** this package is under active development and does not yet run a server.

## Requirements

- PHP 7.3 or later

## Installation

```bash
composer require enricodias/ftp-server
```

## Configuration

The `Config` object describes how the server should run. It can be used in three ways, depending on how much of the package's functionality you need.

### Single server, plain FTP

The simplest setup: one server, no encryption, no clustering.

```php
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;

$config = new Config(
  21,                         // main (control) port
  new PortRange(50000, 50100) // passive port range
);
```

### Single server with FTPS

Supplying a `TlsCertificate` enables explicit FTPS (`AUTH TLS`) on the control connection, without enabling clustering.

```php
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;

$config = new Config(
  21,
  new PortRange(50000, 50100),
  new TlsCertificate('/path/to/cert.pem', '/path/to/key.pem')
);
```

### Clustered

To let this node redirect passive transfers to other nodes that own the requested file, provide the full cluster group together: this node's id, the node coordination channel's port, every node in the cluster (including this one), and a shared secret. A TLS certificate is required in this mode, since the inter-node coordination channel is always encrypted; the same certificate also secures the client-facing FTPS connection.

```php
use enricodias\FtpServer\Config\ClusterNode;
use enricodias\FtpServer\Config\Config;
use enricodias\FtpServer\Config\PortRange;
use enricodias\FtpServer\Config\TlsCertificate;

$config = new Config(
    21,
    new PortRange(50000, 50100),
    new TlsCertificate('/path/to/cert.pem', '/path/to/key.pem'),
    'node-a',
    2121,
    [
        new ClusterNode('node-a', '203.0.113.10'),
        new ClusterNode('node-b', '203.0.113.11'),
    ],
    'a-shared-secret'
);
```

The cluster arguments (node id, node channel port, node list, shared secret) are all-or-nothing: providing some but not all of them raises `InvalidConfigException`, as does any other invalid combination.

## Implementing the storage and authentication contracts

Everything the server needs from your application lives under `enricodias\FtpServer\Contract`:

- `AuthenticatorInterface` validates credentials and returns an `AuthResultInterface`.
- `DirectoryReaderInterface` lists, creates, deletes, and renames paths.
- `FileReaderInterface` / `FileWriterInterface` open read/write streams for file content, with offset and append support for resumable transfers.
- `FileLocatorInterface` resolves which cluster node currently owns a given file (used only in clustered mode).

Every method that touches a path receives the authenticated `UserInterface`, so implementations can enforce per-user access rules.

## License

MIT. See [LICENSE.md](LICENSE.md).
