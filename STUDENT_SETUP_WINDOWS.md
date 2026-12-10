# Student setup guide for Windows

San Isidro Labrador Parish Profiling System

## Choose how you want to work

- **Run the project on your PC.** Use XAMPP, the project folder, and the blank `.sql` file I send you. You can edit and test on your own PC.
- **Use the hosted project.** Open the source files in VS Code or your usual code editor and use the hosted site I give you for testing. You can skip XAMPP and the database import. Send your edits through Git or as a ZIP folder so they can be deployed to the hosted site.

## Option 1. Run the project with XAMPP

### 1. Install and start XAMPP

1. Download the **Windows 64-bit installer with PHP 8.2 or newer**. The project’s PHP libraries require at least PHP 8.2. [Download XAMPP](https://www.apachefriends.org/download.html)
2. Run the installer and install to `C:\xampp`. Keep Apache, MySQL, PHP, and phpMyAdmin included.
3. Open **XAMPP Control Panel** from the Start menu. Click **Start** next to **Apache** and **MySQL**. XAMPP labels its MariaDB service **MySQL**. [XAMPP Windows FAQ](https://www.apachefriends.org/faq_windows.html)
4. Open `http://localhost/` in your browser. The XAMPP page should load.

### 2. Copy the project files

1. If you received a ZIP, right-click it in File Explorer and choose **Extract All**.
2. Copy the project folder to `C:\xampp\htdocs` and name it `gintongbutil`. Check that `index.php`, `config.php.example`, and `vendor\autoload.php` are in the following locations.

   ```text
   C:\xampp\htdocs\gintongbutil\index.php
   C:\xampp\htdocs\gintongbutil\config.php.example
   C:\xampp\htdocs\gintongbutil\vendor\autoload.php
   ```

3. Open `C:\xampp\htdocs\gintongbutil` in your code editor. Keep the blank database file in a regular folder such as Downloads, outside `htdocs`.

### 3. Import the blank database

1. Open `http://localhost/phpmyadmin/`.
2. Click **New** in the left sidebar, enter `churchLabrador` as the database name, select `utf8mb4_general_ci` as the collation, and click **Create**.
3. Select `churchLabrador` in the sidebar. Open **Import**, click **Choose File**, and select the blank `.sql` file I sent you. Leave the format as **SQL** and click **Import** at the bottom. [phpMyAdmin import guide](https://docs.phpmyadmin.net/en/latest/import_export.html#import)
4. Wait for the success message. You should see tables such as `users`, `members`, and `events`. If the import reports an unknown collation or a syntax error, send me the first error and the filename so I can check the export against XAMPP’s MariaDB version.

### 4. Set the local database connection

1. In File Explorer, turn on **File name extensions** from the **View** menu. If `config.php` is missing, duplicate `config.php.example` and rename the copy to `config.php`.
2. Open `config.php` in your code editor. Find the four database settings under **Localhost settings** and set them as shown. Leave the rest of the file as it is.

   ```php
   define('DB_SERVER', 'localhost');
   define('DB_USERNAME', 'root');
   define('DB_PASSWORD', '');
   define('DB_NAME', 'churchLabrador');
   ```

3. Save the file. A default local XAMPP install uses `root` with an empty database password. If you set a password for your local database, put it in `DB_PASSWORD`. The database name must match the one you created in phpMyAdmin. [XAMPP Windows FAQ](https://www.apachefriends.org/faq_windows.html)

### 5. Open the app and check your login

Open `http://localhost/gintongbutil/index.php` and sign in with the local test account included in the starter database.

| Username | Password |
| --- | --- |
| `alexm` | `admin@1919` |

Use this account on `localhost` only. If the import has an empty `users` table, create a local test account using the steps below. After signing in, acknowledge the privacy notice to use the dashboard.

Start **Apache** and **MySQL** again in XAMPP whenever you return to work. After saving code changes in your editor, refresh the local page in your browser.

#### Create a local test account if the `users` table is empty

Use these steps only on your own `localhost` database.

1. Open **Command Prompt** from the Windows Start menu and run this command. When it waits for input, type a new password for the local test account and press **Enter**. PHP prints a password hash beginning with `$`. Copy the entire hash.

   ```bat
   C:\xampp\php\php.exe -r "echo password_hash(trim(fgets(STDIN)), PASSWORD_DEFAULT), PHP_EOL;"
   ```

2. In phpMyAdmin, select `churchLabrador`, open the **SQL** tab, and paste the following. Replace `PASTE_HASH_HERE` with the hash and click **Go**.

   ```sql
   INSERT INTO users (full_name, username, password, role)
   VALUES ('Student Test Admin', 'student_admin', 'PASTE_HASH_HERE', 'superadmin');
   ```

3. Sign in at `http://localhost/gintongbutil/index.php` with `student_admin` and the password you typed in Command Prompt.

### If the local app does not open

| What you see | What to check |
| --- | --- |
| `localhost` does not load | Check that Apache is running. If XAMPP reports a port conflict, read the message in the Control Panel log to see which port is in use. |
| `404 Not Found` | Check that `index.php` is directly inside `C:\xampp\htdocs\gintongbutil` and that the browser address matches the folder name. |
| The app shows **Server is Busy**, or reports a database connection error | Check that MySQL is running and that the local database name, username, and password in `config.php` match your setup. |
| `vendor\autoload.php` is missing | Copy the complete `vendor` folder from the project copy I sent you. |

## Option 2. Edit in your code editor and use the hosted site

1. Get the source files from the project folder I sent you or from the Git repository below. Put the project anywhere convenient on your PC, such as `Documents\gintongbutil`.
2. Open the folder in VS Code or your usual code editor and make your changes there. Open the hosted URL I give you to see the current deployed version.
3. Submit your changes through Git or send me a ZIP folder using the steps below. If the hosted site is set to deploy automatically from `main`, your changes will appear after the deployment finishes. Otherwise, wait for me to confirm that your changes were deployed. Then refresh the hosted page and check the part you edited. [Plesk Git deployment guide](https://docs.plesk.com/en-US/obsidian/customer-guide/git-support/using-a-local-repository.75825/)

## Get the files from the Git repository

Use Git to download the project from the Plesk repository. If you already have the project folder and plan to submit a ZIP, you can skip the Git setup.

### Install Git and clone the repository

1. Install Git for Windows. After installation, open **PowerShell** and run `git --version`. If PowerShell was already open during installation, close it and open it again first. [Download Git for Windows](https://git-scm.com/install/windows)
2. In File Explorer, open the folder where you want the project to go, such as **Documents**. Type `powershell` in the File Explorer address bar and press **Enter** to open PowerShell in that folder.
3. Copy and run the first command to download branch `main` into a new folder named `gintongbutil-source`. If Git asks for a username, enter `himergex4326`. Enter the repository password I send you separately when prompted. Once the download finishes, run the second command to enter the project folder. [Git clone documentation](https://git-scm.com/docs/git-clone)

   ```powershell
   git clone --branch main "https://himergex4326@mdapps.hfnconsultancy.com/plesk-git/mdapps.git" gintongbutil-source
   cd gintongbutil-source
   ```

   If Git says the destination already exists, choose a different folder name and use it in both commands.

### Set your Git name and email

Run these commands once in PowerShell. Use your own name and email so I can tell who made each change. Use `himergex4326` when Git asks for your Plesk sign-in. [Git first-time setup guide](https://git-scm.com/book/en/v2/Getting-Started-First-Time-Git-Setup)

```powershell
git config --global user.name "Your Full Name"
git config --global user.email "you@example.com"
git config --global user.name
git config --global user.email
```

The last two commands should print your name and email.

## Submit your work

### Upload through Git

1. Use the repository I gave you permission to upload to. Open PowerShell in your clone. If you only have read access, use the ZIP option.
2. Run `git status` and check that it says **On branch main**. If you are on another branch, switch to `main` before making edits. If you made edits in the XAMPP copy or an extracted ZIP, copy the changed files into the matching locations in the clone after checking the branch. [Git switch documentation](https://git-scm.com/docs/git-switch)

   ```powershell
   git switch main
   ```

3. Add only the files you changed. Replace `index.php` with one of your changed file paths and repeat the `git add` command for any others. Use `git status` to check the files under **Changes to be committed** before you commit. [Git recording changes guide](https://git-scm.com/book/en/v2/Git-Basics-Recording-Changes-to-the-Repository)

   ```powershell
   git add -- index.php
   git status
   git commit -m "Describe your changes here"
   ```

4. Bring in any changes already uploaded to `main`. If Git reports a conflict, send me the message before you push. [Git pull documentation](https://git-scm.com/docs/git-pull)

   ```powershell
   git pull --rebase origin main
   ```

5. Once the pull succeeds, upload your work to `main` and let me know what you changed. If the assigned repository is connected to the hosted site, this push may publish your changes there. [Git push documentation](https://git-scm.com/docs/git-push)

   ```powershell
   git push origin main
   ```

### Send the project folder as a ZIP

1. Make a separate copy of your project folder and name it `GintongButil-YourName`.
2. Keep your edited files in their original folders and include `config.php.example`. Leave out `config.php`, the `.git` folder, database exports, and any files containing real parish data or passwords.
3. In File Explorer, right-click the submission folder and choose **Compress to ZIP file** or **Send to > Compressed (zipped) folder**, depending on your Windows version.
4. Open the ZIP to check that it contains your changed code. Send me the ZIP and a short list of what you changed.
