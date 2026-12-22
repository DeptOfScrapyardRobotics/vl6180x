# Security Policy

## Supported versions

vl6180x is pre-1.0. No 0.x release receives security fixes or advisories; fixes land
in the next release line. Security support starts with 1.0.

| Version | Security fixes |
|---------|----------------|
| < 1.0   | No             |

## Reporting a vulnerability

Please don't open a public issue for a security problem.

Report it privately through GitHub: the **Report a vulnerability** button on this repository's
**Security** tab. If that isn't available, email **info@projectsaturnstudios.com**.

Include what you found, the affected version, the adapter and hardware in use, and steps to
reproduce. Reports are read and weighed for the release line in development; before 1.0 there is
no response-time commitment.

## Security model

vl6180x is plain PHP. It reads and writes a sensor's registers over the I2C transport
`scrapyard-io/framework` hands it, and holds no native code of its own. What a PHP process may
touch is decided below it: the adapter (`microscrap/scrapyard-linux` over ext-posi,
`microscrap/scrapyard-ftdi` over ext-ftdi) and the operating system's permissions on the I2C or USB
device. Grant those through device groups or udev rules scoped to the hardware, not by running PHP
as root.

- **Configuration is trusted input.** `conjure()` connects whatever bus and address the
  `circuits.vl6180x` config names. Keep that config under the app's control.
- **Bus results are checked.** Every register conversation is one checked transaction; a refused or
  short one throws instead of returning partial data.
- **Readings are data.** Millimetres, counts and lux come from the sensor; an app that acts on them decides what
  each may do.

A report is in scope when this package writes a register it was not asked to, or lets a
well-formed call leave the sensor in a state its settings do not describe. Weaknesses in
an adapter or extension belong to that package's own policy.
