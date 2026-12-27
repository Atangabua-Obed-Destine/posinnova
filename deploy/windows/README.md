# I-NNOVA POS on a Windows computer, without XAMPP

For a shop's own server: a **new business** (go to "A new business" below), or moving an installation from XAMPP to a new drive or a
new computer (steps 1 to 5). The database, the web server and the
remote access run as Windows services: they start with the computer, before anybody signs in.

Open **PowerShell as administrator** for every step (right-click Start > Terminal (Admin)). Copy the lines from this page.

## A new business

The computer needs Windows 10 or 11 (64-bit) with its updates, an up-to-date browser, and the internet. No XAMPP, no Git, nothing else.

```powershell
cd $env:TEMP
curl.exe -fLO https://raw.githubusercontent.com/Atangabua-Obed-Destine/posinnova/clinic-phases-1-5/deploy/windows/setup.ps1
powershell -ExecutionPolicy Bypass -File setup.ps1 -New
```

1. If it asks for the **tunnel key**: paste it, or press Enter. Without a tunnel the system works inside the business only; it can be
   added any day (see "Remote access").
2. It ends with a green **READY** and a **link**. Open the link on this computer, name the business and make its owner's account.
   The link works once, for 7 days. If it is lost, run the last line again: it gives a new one, until the business exists.
3. In the router, reserve this computer's address (DHCP reservation): the other computers use it.
4. Restart the computer, do not sign in, and open the system from another computer of the business.
5. Backups: see step 5 below.

To give another address to the computers, add for example `-Url http://192.168.1.10/posinnova/public`.

### Remote access

1. On the Cloudflare page: Networking > Tunnels > create a tunnel (Cloudflared), and give it the name of the business.
2. In its **Routes**, add a published application: the subdomain, the domain, no path, service `HTTP`, `localhost:80`.
3. Copy the command shown for Windows. Paste it when the setup asks for the tunnel key, or later run in PowerShell (Admin):
   `C:\innova\cloudflared\cloudflared.exe service install THE-KEY`

A tunnel that says "locally managed" was made from a computer: it takes no routes on that page. The setup gives it its route by itself.

## 1. On the OLD drive: save everything

Stop all sales first. MySQL must be running in XAMPP. Plug in a USB disk (here `E:`).

```powershell
cd $env:TEMP
curl.exe -fLO https://raw.githubusercontent.com/Atangabua-Obed-Destine/posinnova/clinic-phases-1-5/deploy/windows/save-old.ps1
powershell -ExecutionPolicy Bypass -File save-old.ps1 -To E:\innova-save
```

**The old drive is already out of its computer?** Connect it to the new one (USB case, or as a second drive), look up its letter in
This PC (here `F:`), and give its XAMPP folder. Nothing is written on it; its database is copied and opened on this computer.

```powershell
powershell -ExecutionPolicy Bypass -File save-old.ps1 -To E:\innova-save -Old F:\xampp
```

It must end with a green **SAVED**. If it says **STOP**, do not remove the old drive.
Then copy the folder `E:\innova-save` to a second disk. Keep the old drive untouched for at least a month.

## 2. The new drive

1. Install Windows 10 or 11 (64-bit), its updates, and connect it to the internet.
2. Plug in the USB disk and note its letter.
3. Do not install XAMPP.

## 3. Set everything up

```powershell
cd $env:TEMP
curl.exe -fLO https://raw.githubusercontent.com/Atangabua-Obed-Destine/posinnova/clinic-phases-1-5/deploy/windows/setup.ps1
powershell -ExecutionPolicy Bypass -File setup.ps1 -From E:\innova-save
```

It takes 15 to 45 minutes, depending on the internet. If the connection drops, run the last line again: it carries on.
If it asks for the **tunnel key**: Cloudflare dashboard > Zero Trust > Networks > Tunnels > the tunnel > Configure > Windows, and
paste the whole command shown there.

It must end with a green **READY**.

## 4. Check

1. The last sales, the stock of a few products and today's totals are the same as before.
2. **Restart the computer and do not sign in.** Open the internet address from a phone on mobile data: it must open.
3. Open the address `http://…/posinnova/public` from another computer of the shop. If its number changed, give this computer the
   old one in the router (DHCP reservation).
4. Print a receipt.

## 5. Backups

A copy of the database is made every day at 13:00 and 20:00 in `C:\innova\backups` (30 days). To have it on a USB disk too, make a
folder named `innova-backups` on that disk and leave it plugged in. What was done is written in `C:\innova\logs\backup.log`.

## If something is wrong

| | |
|---|---|
| Error 500 on every page after the first setup | Download setup.ps1 again and run it again: the data is kept |
| Empty page or 503 from outside, but it works inside | The tunnel has no route: run the setup again |
| "mysqldump was not found" when updating | Close PowerShell, open a new one as administrator |
| Sign-in page partly white | The browser is too old: update it |

## Later

| | |
|---|---|
| Update the program | `cd C:\innova\www\posinnova` then `php artisan innova:update` |
| See the services | `Get-Service InnovaDB, InnovaWeb, Cloudflared` |
| Restart them | `Restart-Service InnovaWeb` (or the other names) |
| What went wrong | `C:\innova\logs`, and `C:\innova\data\database.log` |
