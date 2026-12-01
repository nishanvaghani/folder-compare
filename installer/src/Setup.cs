// FolderCompare-Setup.exe — one-click, per-user installer (no administrator rights).
//
// The application files (app, bundled PHP, demo data, FolderCompare.exe) are embedded
// as "payload.zip". Installs to %LOCALAPPDATA%\Programs\FolderCompare, adds Start menu
// and desktop shortcuts and an entry in Settings → Apps.
//
//   FolderCompare-Setup.exe            normal install with a small window
//   FolderCompare-Setup.exe /silent    install without any window (IT deployment)
using System;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.IO.Compression;
using System.Reflection;
using System.Threading;
using System.Windows.Forms;

[assembly: AssemblyTitle("Folder Compare Setup")]
[assembly: AssemblyProduct("Folder Compare")]
[assembly: AssemblyDescription("Installs Folder Compare")]

namespace FolderCompare
{
    static class SetupProgram
    {
        [STAThread]
        static int Main(string[] args)
        {
            foreach (string arg in args)
            {
                string a = arg.ToLowerInvariant();
                if (a == "/silent" || a == "--silent" || a == "/s")
                {
                    try
                    {
                        new Installer().Run(null);
                        return 0;
                    }
                    catch (Exception e)
                    {
                        Console.Error.WriteLine(e.Message);
                        return 1;
                    }
                }
            }

            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new SetupForm());
            return 0;
        }
    }

    /// <summary>Extracts the embedded payload and registers the app.</summary>
    class Installer
    {
        public readonly string InstallDir = Installation.DefaultInstallDir;

        /// <param name="progress">Receives 0..100; may be null.</param>
        public void Run(Action<int> progress)
        {
            Stream payload = Assembly.GetExecutingAssembly().GetManifestResourceStream("payload.zip");
            if (payload == null) throw new Exception("The installer is damaged (payload missing). Please download it again.");

            // Update: stop the running app and replace the program files (user data is kept).
            Installation.StopRunning(InstallDir);
            Installation.TryDeleteDirectory(InstallDir);
            if (Directory.Exists(InstallDir))
            {
                throw new Exception("The previous version could not be removed from " + InstallDir +
                    ". Close Folder Compare and any window or program using that folder, then try again.");
            }

            string demoDir = Path.Combine(Installation.DataDir, "Demo");
            bool installDemo = !Directory.Exists(demoDir);
            long totalBytes = 0;

            using (ZipArchive zip = new ZipArchive(payload, ZipArchiveMode.Read))
            {
                int count = zip.Entries.Count;
                int done = 0;
                foreach (ZipArchiveEntry entry in zip.Entries)
                {
                    string name = entry.FullName.Replace('/', '\\');
                    string root = InstallDir;
                    if (name.StartsWith("demo\\", StringComparison.OrdinalIgnoreCase))
                    {
                        if (!installDemo) { done++; continue; }
                        root = demoDir;
                        name = name.Substring(5);
                    }

                    string target = Path.GetFullPath(Path.Combine(root, name));
                    if (!target.StartsWith(root + "\\", StringComparison.OrdinalIgnoreCase)) continue;

                    if (entry.FullName.EndsWith("/"))
                    {
                        Directory.CreateDirectory(target);
                    }
                    else
                    {
                        Directory.CreateDirectory(Path.GetDirectoryName(target));
                        using (Stream input = entry.Open())
                        using (FileStream output = File.Create(target))
                        {
                            input.CopyTo(output);
                        }
                        File.SetLastWriteTime(target, entry.LastWriteTime.DateTime);
                        totalBytes += entry.Length;
                    }

                    done++;
                    if (progress != null && (done % 25 == 0 || done == count)) progress(done * 95 / count);
                }
            }

            string exe = Path.Combine(InstallDir, Installation.ExeName);
            Installation.CreateShortcut(Installation.StartMenuShortcut, exe, "", "Compare folders and files");
            Installation.CreateShortcut(Installation.DesktopShortcut, exe, "", "Compare folders and files");
            Installation.WriteUninstallEntry(InstallDir, BuildInfo.Version, totalBytes / 1024);
            if (progress != null) progress(100);
        }

        public void Launch()
        {
            Process.Start(new ProcessStartInfo(Path.Combine(InstallDir, Installation.ExeName)) { UseShellExecute = true });
        }
    }

    /// <summary>The installer window: Install → progress → Finish.</summary>
    class SetupForm : Form
    {
        readonly Installer installer = new Installer();
        readonly Label status = new Label();
        readonly ProgressBar bar = new ProgressBar();
        readonly CheckBox openNow = new CheckBox();
        readonly Button primary = new Button();
        readonly Button cancel = new Button();
        bool finished;

        public SetupForm()
        {
            string installed = Installation.InstalledVersion();
            bool isUpdate = installed != null;

            Text = "Folder Compare Setup";
            Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);
            FormBorderStyle = FormBorderStyle.FixedDialog;
            MaximizeBox = false;
            MinimizeBox = false;
            StartPosition = FormStartPosition.CenterScreen;
            BackColor = Color.White;
            Font = new Font("Segoe UI", 9.5f);
            ClientSize = new Size(500, 300);

            PictureBox logo = new PictureBox();
            logo.Image = LoadLogo();
            logo.SizeMode = PictureBoxSizeMode.Zoom;
            logo.SetBounds(28, 28, 64, 64);

            Label title = new Label();
            title.Text = "Folder Compare";
            title.Font = new Font("Segoe UI Semibold", 18f);
            title.AutoSize = true;
            title.Location = new Point(108, 30);

            Label subtitle = new Label();
            subtitle.Text = "See exactly what changed between folders and files —\nExcel, PDF, Word, images and more.";
            subtitle.ForeColor = Color.FromArgb(71, 85, 105);
            subtitle.AutoSize = true;
            subtitle.Location = new Point(110, 68);

            status.Text = isUpdate
                ? "Folder Compare " + installed + " is installed. Click Update to install version " + BuildInfo.Version + ".\nYour settings and files are kept."
                : "Click Install to set up Folder Compare. It takes a few seconds.\nNo administrator rights are needed.";
            status.ForeColor = Color.FromArgb(51, 65, 85);
            status.SetBounds(28, 130, 444, 48);

            bar.SetBounds(28, 186, 444, 14);
            bar.Visible = false;

            openNow.Text = "Open Folder Compare now";
            openNow.Checked = true;
            openNow.AutoSize = true;
            openNow.Location = new Point(28, 188);
            openNow.Visible = false;

            Panel footer = new Panel();
            footer.BackColor = Color.FromArgb(245, 247, 251);
            footer.SetBounds(0, 236, 500, 64);

            primary.Text = isUpdate ? "Update" : "Install";
            primary.SetBounds(282, 16, 100, 32);
            primary.BackColor = Color.FromArgb(37, 99, 235);
            primary.ForeColor = Color.White;
            primary.FlatStyle = FlatStyle.Flat;
            primary.FlatAppearance.BorderSize = 0;
            primary.Click += OnPrimaryClick;

            cancel.Text = "Cancel";
            cancel.SetBounds(390, 16, 90, 32);
            cancel.FlatStyle = FlatStyle.System;
            cancel.Click += delegate { Close(); };

            footer.Controls.Add(primary);
            footer.Controls.Add(cancel);
            Controls.AddRange(new Control[] { logo, title, subtitle, status, bar, openNow, footer });
            AcceptButton = primary;
        }

        static Image LoadLogo()
        {
            Stream icon = Assembly.GetExecutingAssembly().GetManifestResourceStream("app.ico");
            if (icon != null)
            {
                try { return new Icon(icon, 64, 64).ToBitmap(); }
                catch (Exception) { }
            }
            return Icon.ExtractAssociatedIcon(Application.ExecutablePath).ToBitmap();
        }

        void OnPrimaryClick(object sender, EventArgs e)
        {
            if (finished)
            {
                if (openNow.Checked) installer.Launch();
                Close();
                return;
            }

            primary.Enabled = false;
            cancel.Enabled = false;
            bar.Visible = true;
            status.Text = "Installing Folder Compare…";

            Thread worker = new Thread(delegate ()
            {
                try
                {
                    installer.Run(delegate (int percent) { BeginInvoke((MethodInvoker)delegate { bar.Value = percent; }); });
                    BeginInvoke((MethodInvoker)ShowFinished);
                }
                catch (Exception ex)
                {
                    BeginInvoke((MethodInvoker)delegate { ShowFailed(ex.Message); });
                }
            });
            worker.IsBackground = true;
            worker.Start();
        }

        void ShowFinished()
        {
            finished = true;
            bar.Visible = false;
            openNow.Visible = true;
            status.Text = "✔  Folder Compare is ready.\nYou'll find it in the Start menu and on your desktop.";
            status.ForeColor = Color.FromArgb(21, 128, 61);
            primary.Text = "Finish";
            primary.Enabled = true;
            cancel.Visible = false;
            primary.Focus();
        }

        void ShowFailed(string message)
        {
            bar.Visible = false;
            status.Text = "Installation failed: " + message;
            status.ForeColor = Color.FromArgb(185, 28, 28);
            primary.Text = "Try again";
            primary.Enabled = true;
            cancel.Enabled = true;
        }
    }
}
