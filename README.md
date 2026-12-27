# opnsense-notify

An OPNsense plugin (`os-notify-update`) that POSTs JSON webhook events to any HTTP(S) endpoint.

The first event is a firmware update alert: when updates are pending, the firewall sends
`firmware.update_available` with the package list. A test event is also available.

The plugin lives in [`sysutils/notify-update/`](sysutils/notify-update/). Its full docs,
including the payload format and how to add event types, are in that directory's
[README](sysutils/notify-update/README.md).

## Install from the web GUI

The plugin is published as a signed package repository on GitHub Pages. OPNsense has no GUI
setting for adding a repository, so run this once from a root shell on the firewall:

```sh
mkdir -p /usr/local/etc/pkg/keys
fetch -o /usr/local/etc/pkg/keys/notify-update.pub https://binary141.github.io/opnsense-notify/notify-update.pub
fetch -o /usr/local/etc/pkg/repos/notify-update.conf https://binary141.github.io/opnsense-notify/notify-update.conf
```

Then, in the web GUI:

1. Go to **System → Firmware → Status** and click **Check for updates**.
2. Go to **System → Firmware → Plugins** and install `os-notify-update`. It comes from a
   third-party repository, so you may need to enable the display of community plugins.

New versions arrive with normal firmware updates.

If you installed the plugin by hand before, remove it first (`pkg delete os-notify-update`).

## Configure

1. Go to **Services → Notify Update Alerts**, set the endpoint URL
   (and an optional bearer token or extra headers), then **Save**.
2. Click **Send test event** to confirm the endpoint receives it.
3. Schedule the check under **System → Settings → Cron** by selecting
   **Notify firmware update check**.

## Publishing

[`publish.yml`](.github/workflows/publish.yml) builds the package on FreeBSD, signs the
repository and deploys it to GitHub Pages on each push to `main` that changes the plugin.

One-time setup:

1. In the GitHub repository, go to **Settings → Pages** and set **Source** to **GitHub Actions**.
2. Create the signing key outside the checkout and store it as an Actions secret:
   ```sh
   (umask 077 && openssl genrsa -out ~/notify-update.key 4096)
   gh secret set PKG_SIGNING_KEY --repo binary141/opnsense-notify < ~/notify-update.key
   ```
3. Keep a backup of the key somewhere safe. If you replace it, every firewall has to fetch
   `notify-update.pub` again.

To release a change, raise `PLUGIN_VERSION` in the
[plugin Makefile](sysutils/notify-update/Makefile). Firewalls ignore a rebuild with the same version.

The build uses the OPNsense `stable/26.7` plugins branch, set in
[`scripts/build-repo.sh`](scripts/build-repo.sh). Update it when you move to a new release series.

Anything this repository serves is installed as root. The signature protects against altered
files on the hosting side, but not against someone who controls the GitHub account, so
protect that account with two-factor authentication.

# Manual installation

Use this to test a change on a firewall before publishing it.

## 1. Enable SSH on OPNsense

1. Go to **System → Settings → Administration → Secure Shell**.
2. Check **Enable Secure Shell**.
3. Check **Permit root user login**, or use an admin user with a login shell.
4. Optionally, paste your public key into **System → Access → Users → (user) → Authorized keys**.
5. Click **Save**.

## 2. Copy the plugin from your desktop

```sh
scp -r ./notify-update root@<firewall-ip>:/tmp/
```

On Windows, use WinSCP to upload the folder to `/tmp/`.

## 3. Get the plugins build tree and move the plugin into it

SSH in (`ssh root@<firewall-ip>`), pick option **8 (Shell)**, then:

```sh
opnsense-code plugins                             # one-time: clones the build tree to /usr/plugins
rm -rf /usr/plugins/sysutils/notify-update        # clear any older copy
mv /tmp/notify-update /usr/plugins/sysutils/
ls /usr/plugins/sysutils/notify-update/Makefile   # should exist, not one folder deeper
```

## 4. Build and install

```sh
cd /usr/plugins/sysutils/notify-update
make clean package
pkg add -f work/pkg/os-notify-update-*.pkg
service configd restart
configctl webgui restart
```

## 5. Verify

```sh
pkg info os-notify-update        # shows the installed version
configctl notifyupdate test      # sends a test notification
```

Then in the web interface:

- Check for the plugin's page under **Services**.
- Add the cron job under **System → Settings → Cron**.

## Updating after a change

Repeat steps 2 to 4. Once the plugin is in place, you can instead copy the files over again and run:

```sh
cd /usr/plugins/sysutils/notify-update && make clean upgrade && service configd restart
```

## Removing it

```sh
pkg delete os-notify-update && service configd restart
```
