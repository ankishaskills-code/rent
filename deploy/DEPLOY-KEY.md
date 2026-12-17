# Server deploy key (private GitHub repository)

When the repository is **private**, the server needs its own read-only key to download code and the Android app.
Without it, `update.sh` stops with "could not get the latest code from GitHub".
Do this once. Never type your GitHub password on the server.

App user: `rentmyghar` · Code folder: `/var/www/rentmyghar/app` · Repository: `ankishaskills-code/rent`

## 1. Log in to the server

From your computer (Windows: PowerShell or Command Prompt; Mac/Linux: Terminal; phone: Termux/JuiceSSH):

```bash
ssh root@187.55.162.92
```

Or use **Hostinger → VPS → Browser terminal**.

## 2. Make the key (on the server)

```bash
sudo -u rentmyghar -H bash -c 'mkdir -p ~/.ssh && chmod 700 ~/.ssh && ssh-keygen -t ed25519 -N "" -C rentmyghar-server -f ~/.ssh/id_ed25519'
```

If it asks "Overwrite (y/n)?", a key already exists: answer `n` and go on.

## 3. Show the public key and copy it

```bash
sudo -u rentmyghar -H bash -c 'cat ~/.ssh/id_ed25519.pub'
```

Copy the whole line starting with `ssh-ed25519`. This is the **public** key; it is safe to copy.
(The private key `id_ed25519` never leaves the server.)

## 4. Add it on GitHub

1. github.com → repository **rent** → **Settings** → **Deploy keys** → **Add deploy key**
2. Title: `RentMyGhar server`
3. Key: paste the line
4. **Do not** tick "Allow write access"
5. **Add key**

## 5. Connect the server to GitHub

```bash
sudo -u rentmyghar -H ssh -o StrictHostKeyChecking=accept-new -T git@github.com
```

Expected: `Hi ankishaskills-code/rent! You've successfully authenticated, but GitHub does not provide shell access.`
(That message is success.)

```bash
cd /var/www/rentmyghar/app && sudo -u rentmyghar git remote set-url origin git@github.com:ankishaskills-code/rent.git
```

## 6. Check and update

```bash
cd /var/www/rentmyghar/app && sudo -u rentmyghar git fetch && echo OK
```

```bash
sudo bash /var/www/rentmyghar/app/deploy/update.sh
```

## Problems

| Message | Fix |
|---|---|
| `Permission denied (publickey)` | Step 4 not saved, or a different key was pasted. Repeat steps 3–4. |
| `Connection timed out` on port 22 | Firewall blocks outgoing SSH. Use GitHub over port 443: run the command below, then step 5 again. |
| `Host key verification failed` | Run the first command of step 5 again. |

Port 443 fallback:

```bash
sudo -u rentmyghar -H bash -c 'printf "Host github.com\n  HostName ssh.github.com\n  Port 443\n  User git\n" >> ~/.ssh/config && chmod 600 ~/.ssh/config'
```
