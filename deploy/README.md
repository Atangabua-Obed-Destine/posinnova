# Server pieces kept with the code

Copies of what is installed on the production server for businesses' own domain names
(`/superadmin/domains`). The app works without them (on a developer's PC a domain counts as ready).

| File | Installed at | What it does |
|---|---|---|
| `posinnova-domain-certs` | `/usr/local/sbin/posinnova-domain-certs` (root, mode 755) | Every 10 minutes: for each domain from `artisan innova:domains` that points to the server, writes its nginx site and gets its certificate; tells the app what is ready (`storage/app/domains_covered.txt`, `domains_state.txt`). |
| `posinnova-subdomain-certs` | `/usr/local/sbin/posinnova-subdomain-certs` (root, mode 755) | Every 10 minutes: one certificate for all the businesses' sub-addresses (`artisan innova:subdomains`). Takes turns with the one above. |
| `posinnova-app.nginx` | `/etc/nginx/snippets/posinnova-app.conf` | The app's nginx rules, included by each domain's site. |

One-time setup on the server:

```
sudo install -m 755 deploy/posinnova-domain-certs /usr/local/sbin/posinnova-domain-certs
sudo install -m 644 deploy/posinnova-app.nginx /etc/nginx/snippets/posinnova-app.conf
sudo mkdir -p /etc/nginx/posinnova-domains
echo 'include /etc/nginx/posinnova-domains/*.conf;' | sudo tee /etc/nginx/sites-enabled/posinnova-domains
sudo nginx -t && sudo systemctl reload nginx
echo '*/10 * * * * root /usr/local/sbin/posinnova-domain-certs' | sudo tee -a /etc/cron.d/posinnova-subdomain-certs
```

`.env`: `SERVER_IP=` the server's public IPv4 (what the businesses' DNS must point to).
