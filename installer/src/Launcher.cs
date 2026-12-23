// FolderCompare.exe — starts the bundled PHP server (hidden) and opens the app.
//
//   FolderCompare.exe                     start (or, if already running, just open the window)
//   FolderCompare.exe --no-browser        start without opening a window (testing)
//   FolderCompare.exe --uninstall [--silent]
using System;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Net;
using System.Net.Sockets;
using System.Reflection;
using System.Text;
using System.Threading;
using System.Windows.Forms;
using Microsoft.Win32;

[assembly: AssemblyTitle("Folder Compare")]
[assembly: AssemblyProduct("Folder Compare")]
[assembly: AssemblyDescription("Compare folders and files")]

namespace FolderCompare
{
    static class Program
    {
        [STAThread]
        static int Main(string[] args)
        {
            bool silent = HasArg(args, "--silent");
            if (HasArg(args, "--uninstall")) return Uninstaller.Run(silent);

            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);

            bool firstInstance;
            using (Mutex mutex = new Mutex(true, "Local\\FolderCompare.Launcher", out firstInstance))
            {
                if (!firstInstance)
                {
                    // Already running: just bring up a window.
                    int port = Server.ReadPort();
                    if (port > 0) Browser.Open(port);
                    return 0;
                }

                TrayApp app = new TrayApp(!HasArg(args, "--no-browser"));
                if (!app.Start()) return 1;
                Application.Run(app);
                GC.KeepAlive(mutex);
            }
            return 0;
        }

        static bool HasArg(string[] args, string name)
        {
            foreach (string arg in args)
            {
                if (string.Equals(arg, name, StringComparison.OrdinalIgnoreCase)) return true;
            }
            return false;
        }
    }

    /// <summary>The bundled PHP built-in web server, bound to 127.0.0.1 only.</summary>
    static class Server
    {
        const int PreferredPort = 47815;

        public static string InstallDir
        {
            get { return AppDomain.CurrentDomain.BaseDirectory.TrimEnd('\\'); }
        }

        static string PortFile
        {
            get { return Path.Combine(Installation.DataDir, "port.txt"); }
        }

        public static string LogFile
        {
            get { return Path.Combine(Path.Combine(Installation.DataDir, "logs"), "server.log"); }
        }

        public static int ReadPort()
        {
            try { return int.Parse(File.ReadAllText(PortFile).Trim()); }
            catch (Exception) { return 0; }
        }

        public static void WritePort(int port)
        {
            File.WriteAllText(PortFile, port.ToString());
        }

        public static void ClearPort()
        {
            Installation.TryDeleteFile(PortFile);
        }

        /// <summary>A fixed port keeps the app's address (and window size) stable; fall back to any free port.</summary>
        public static int FindFreePort()
        {
            for (int port = PreferredPort; port < PreferredPort + 20; port++)
            {
                if (IsFree(port)) return port;
            }
            TcpListener listener = new TcpListener(IPAddress.Loopback, 0);
            listener.Start();
            int free = ((IPEndPoint)listener.LocalEndpoint).Port;
            listener.Stop();
            return free;
        }

        static bool IsFree(int port)
        {
            try
            {
                TcpListener listener = new TcpListener(IPAddress.Loopback, port);
                listener.Start();
                listener.Stop();
                return true;
            }
            catch (SocketException)
            {
                return false;
            }
        }

        public static bool IsListening(int port)
        {
            try
            {
                using (TcpClient client = new TcpClient())
                {
                    IAsyncResult result = client.BeginConnect(IPAddress.Loopback, port, null, null);
                    bool connected = result.AsyncWaitHandle.WaitOne(300) && client.Connected;
                    if (connected) client.EndConnect(result);
                    return connected;
                }
            }
            catch (Exception)
            {
                return false;
            }
        }

        public static ProcessStartInfo StartInfo(int port)
        {
            string phpDir = Path.Combine(InstallDir, "php");
            string appDir = Path.Combine(InstallDir, "app");
            string data = Installation.DataDir;

            StringBuilder args = new StringBuilder();
            args.Append("-c ").Append(Quote(Path.Combine(phpDir, "php.ini")));
            args.Append(" -d ").Append(Quote("extension_dir=" + Path.Combine(phpDir, "ext")));
            args.Append(" -d ").Append(Quote("error_log=" + Path.Combine(Path.Combine(data, "logs"), "php-error.log")));
            args.Append(" -d ").Append(Quote("session.save_path=" + Path.Combine(data, "sessions")));
            // OPcache on Windows: a private shared-memory cache per installation. Other PHP copies of
            // the same build would otherwise attach to it and fail with "Opcode handlers are unusable
            // due to ASLR". Only one server runs per installation (single-instance launcher, stopped
            // before updates). No opcache.file_cache: it mirrors full source paths and creates
            // paths longer than Windows' 260-character limit (broke updates in 1.0.1/1.0.2).
            args.Append(" -d ").Append(Quote("opcache.cache_id=FolderCompare-" + ((uint)InstallDir.ToLowerInvariant().GetHashCode()).ToString("x8")));
            args.Append(" -S 127.0.0.1:").Append(port);
            args.Append(" -t ").Append(Quote(Path.Combine(appDir, "public")));

            ProcessStartInfo info = new ProcessStartInfo(Path.Combine(phpDir, "php.exe"), args.ToString());
            info.WorkingDirectory = appDir;
            info.UseShellExecute = false;
            info.CreateNoWindow = true;
            info.RedirectStandardOutput = true;
            info.RedirectStandardError = true;
            info.EnvironmentVariables["FOLDER_COMPARE_DESKTOP"] = "1";
            info.EnvironmentVariables["FOLDER_COMPARE_DATA"] = data;
            info.EnvironmentVariables["PHPRC"] = phpDir;
            return info;
        }

        static string Quote(string value)
        {
            return "\"" + value + "\"";
        }
    }

    /// <summary>Opens the app in its own window (Edge "app" mode), or in the default browser.</summary>
    static class Browser
    {
        public static void Open(int port)
        {
            string url = "http://127.0.0.1:" + port + "/";
            string edge = FindEdge();
            if (edge != null)
            {
                try
                {
                    ProcessStartInfo info = new ProcessStartInfo(edge, "--app=" + url + " --window-size=1400,900");
                    info.UseShellExecute = false;
                    Process.Start(info);
                    return;
                }
                catch (Exception) { }
            }
            Process.Start(new ProcessStartInfo(url) { UseShellExecute = true });
        }

        static string FindEdge()
        {
            foreach (RegistryKey root in new[] { Registry.CurrentUser, Registry.LocalMachine })
            {
                using (RegistryKey key = root.OpenSubKey(@"SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\msedge.exe"))
                {
                    string path = key == null ? null : key.GetValue(null) as string;
                    if (!string.IsNullOrEmpty(path) && File.Exists(path)) return path;
                }
            }
            foreach (Environment.SpecialFolder folder in new[] { Environment.SpecialFolder.ProgramFilesX86, Environment.SpecialFolder.ProgramFiles })
            {
                string path = Path.Combine(Environment.GetFolderPath(folder), @"Microsoft\Edge\Application\msedge.exe");
                if (File.Exists(path)) return path;
            }
            return null;
        }
    }

    /// <summary>Runs the server and shows the tray icon (Open / Quit).</summary>
    class TrayApp : ApplicationContext
    {
        readonly bool openWindow;
        readonly object logLock = new object();
        Process php;
        NotifyIcon tray;
        Control ui;
        StreamWriter log;
        int port;
        bool quitting;

        public TrayApp(bool openWindow)
        {
            this.openWindow = openWindow;
        }

        public bool Start()
        {
            try
            {
                foreach (string dir in new[] { "logs", "sessions" })
                {
                    Directory.CreateDirectory(Path.Combine(Installation.DataDir, dir));
                }
                // A server left behind by a crash would hold files and a port.
                Installation.StopRunning(Server.InstallDir);

                ui = new Control();
                ui.CreateControl();

                log = new StreamWriter(Server.LogFile, false, Encoding.UTF8);
                log.AutoFlush = true;

                port = Server.FindFreePort();
                php = new Process();
                php.StartInfo = Server.StartInfo(port);
                php.EnableRaisingEvents = true;
                php.OutputDataReceived += WriteLog;
                php.ErrorDataReceived += WriteLog;
                php.Exited += OnServerExited;
                php.Start();
                php.BeginOutputReadLine();
                php.BeginErrorReadLine();

                DateTime deadline = DateTime.Now.AddSeconds(20);
                while (!Server.IsListening(port))
                {
                    if (php.HasExited) throw new Exception("The built-in server stopped while starting.");
                    if (DateTime.Now > deadline) throw new Exception("The built-in server did not start in time.");
                    Thread.Sleep(150);
                }

                Server.WritePort(port);
                CreateTrayIcon();
                if (openWindow) Browser.Open(port);
                return true;
            }
            catch (Exception e)
            {
                StopServer();
                MessageBox.Show("Folder Compare could not start.\n\n" + e.Message + "\n\nDetails: " + Server.LogFile,
                    Installation.AppName, MessageBoxButtons.OK, MessageBoxIcon.Error);
                return false;
            }
        }

        void CreateTrayIcon()
        {
            ContextMenuStrip menu = new ContextMenuStrip();
            ToolStripItem open = menu.Items.Add("Open Folder Compare", null, delegate { Browser.Open(port); });
            open.Font = new Font(open.Font, FontStyle.Bold);
            menu.Items.Add(new ToolStripSeparator());
            menu.Items.Add("Quit", null, delegate { Quit(); });

            tray = new NotifyIcon();
            tray.Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);
            tray.Text = Installation.AppName + " is running";
            tray.ContextMenuStrip = menu;
            tray.DoubleClick += delegate { Browser.Open(port); };
            tray.Visible = true;

            string marker = Path.Combine(Installation.DataDir, "tray-hint-shown");
            if (!File.Exists(marker))
            {
                tray.ShowBalloonTip(6000, "Folder Compare is running",
                    "Use this icon to open Folder Compare again, or to quit it.", ToolTipIcon.Info);
                File.WriteAllText(marker, DateTime.Now.ToString("s"));
            }
        }

        void WriteLog(object sender, DataReceivedEventArgs e)
        {
            if (e.Data == null) return;
            lock (logLock)
            {
                try { log.WriteLine(e.Data); }
                catch (Exception) { }
            }
        }

        void OnServerExited(object sender, EventArgs e)
        {
            if (quitting) return;
            ui.BeginInvoke((MethodInvoker)delegate
            {
                MessageBox.Show("Folder Compare stopped unexpectedly. Please start it again.\n\nDetails: " + Server.LogFile,
                    Installation.AppName, MessageBoxButtons.OK, MessageBoxIcon.Warning);
                Quit();
            });
        }

        void Quit()
        {
            quitting = true;
            if (tray != null) tray.Visible = false;
            StopServer();
            Server.ClearPort();
            ExitThread();
        }

        void StopServer()
        {
            try
            {
                if (php != null && !php.HasExited)
                {
                    php.Kill();
                    php.WaitForExit(3000);
                }
            }
            catch (Exception) { }
            lock (logLock)
            {
                if (log != null) { log.Dispose(); log = null; }
            }
        }
    }

    /// <summary>Settings → Apps → Uninstall, or "FolderCompare.exe --uninstall".</summary>
    static class Uninstaller
    {
        public static int Run(bool silent)
        {
            // This deletes the folder the exe runs from: only ever do that for the real installation.
            string installDir = Server.InstallDir;
            if (!string.Equals(Path.GetFullPath(installDir).TrimEnd('\\'),
                    Path.GetFullPath(Installation.DefaultInstallDir).TrimEnd('\\'), StringComparison.OrdinalIgnoreCase))
            {
                if (!silent)
                {
                    MessageBox.Show("This copy of Folder Compare is not the installed program, so nothing was removed.\n" +
                        "Use Settings > Apps > Folder Compare > Uninstall instead.", Installation.AppName,
                        MessageBoxButtons.OK, MessageBoxIcon.Error);
                }
                return 1;
            }

            if (!silent && MessageBox.Show("Remove Folder Compare from this computer?", Installation.AppName,
                    MessageBoxButtons.YesNo, MessageBoxIcon.Question) != DialogResult.Yes)
            {
                return 1;
            }

            Installation.StopRunning(installDir);
            Installation.RemoveShortcuts();
            Installation.RemoveUninstallEntry();

            // Remove app data except a user's own config.php and the comparison history (kept in case of reinstall).
            string data = Installation.DataDir;
            foreach (string dir in new[] { "workspaces", "sessions", "logs", "Demo" })
            {
                Installation.TryDeleteDirectory(Path.Combine(data, dir));
            }
            foreach (string file in new[] { "port.txt", "tray-hint-shown" })
            {
                Installation.TryDeleteFile(Path.Combine(data, file));
            }
            try
            {
                if (Directory.Exists(data) && Directory.GetFileSystemEntries(data).Length == 0) Directory.Delete(data);
            }
            catch (Exception) { }

            // This program runs from the folder being removed: delete it after we exit.
            ProcessStartInfo cleanup = new ProcessStartInfo("cmd.exe",
                "/c ping 127.0.0.1 -n 3 > nul & rmdir /s /q \"" + Installation.LongPath(installDir) + "\"");
            cleanup.CreateNoWindow = true;
            cleanup.UseShellExecute = false;
            cleanup.WorkingDirectory = Path.GetTempPath();
            Process.Start(cleanup);

            if (!silent)
            {
                MessageBox.Show("Folder Compare has been removed.", Installation.AppName, MessageBoxButtons.OK, MessageBoxIcon.Information);
            }
            return 0;
        }
    }
}
