# Copy to deploy.config.psd1 (gitignored) and fill in.
@{
    # Host alias from ~/.ssh/config (see deploy/README.md)
    SshHost = 'calyx'

    # Path of the git checkout on the server, i.e. the folder containing artisan
    AppDir  = '~/calyx'

    Branch  = 'main'

    # PHP CLI on the server. cPanel's default `php` can be a different version
    # than the site uses; if so point at e.g. /opt/cpanel/ea-php81/root/usr/bin/php
    PhpBin  = 'php'

    SiteUrl = 'https://calyxproperties.co.za/'
}
