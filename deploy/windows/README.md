# I-NNOVA POS on a Windows computer, without XAMPP

For a shop's own server: moving an installation from XAMPP to a new drive or a new computer. The database, the web server and the
remote access run as Windows services: they start with the computer, before anybody signs in.

Open **PowerShell as administrator** for every step (right-click Start > Terminal (Admin)). Copy the lines from this page.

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

## Later

| | |
|---|---|
| Update the program | `cd C:\innova\www\posinnova` then `php artisan innova:update` |
| See the services | `Get-Service InnovaDB, InnovaWeb, Cloudflared` |
| Restart them | `Restart-Service InnovaWeb` (or the other names) |
| What went wrong | `C:\innova\logs`, and `C:\innova\data\database.log` |
