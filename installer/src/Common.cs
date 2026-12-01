// Shared by FolderCompare-Setup.exe and FolderCompare.exe (C# 5 / .NET Framework 4.x).
using System;
using System.Diagnostics;
using System.IO;
using System.Reflection;
using Microsoft.Win32;

namespace FolderCompare
{
    /// <summary>Install locations, shortcuts, the "Apps & features" entry and process control.</summary>
    static class Installation
    {
        public const string AppName = "Folder Compare";
        public const string ExeName = "FolderCompare.exe";
        const string UninstallKey = @"Software\Microsoft\Windows\CurrentVersion\Uninstall\FolderCompare";

        static string LocalAppData
        {
            get { return Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData); }
        }

        /// <summary>Program files, per user: %LOCALAPPDATA%\Programs\FolderCompare (no admin rights needed).</summary>
        public static string DefaultInstallDir
        {
            get { return Path.Combine(Path.Combine(LocalAppData, "Programs"), "FolderCompare"); }
        }

        /// <summary>User data: demo folders, uploads, sessions, logs, optional config.php.</summary>
        public static string DataDir
        {
            get { return Path.Combine(LocalAppData, "FolderCompare"); }
        }

        public static string StartMenuShortcut
        {
            get { return Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.Programs), AppName + ".lnk"); }
        }

        public static string DesktopShortcut
        {
            get { return Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory), AppName + ".lnk"); }
        }

        /// <summary>Stop the app and its PHP server if they run from installDir.</summary>
        public static void StopRunning(string installDir)
        {
            int self = Process.GetCurrentProcess().Id;
            foreach (string name in new[] { "FolderCompare", "php" })
            {
                foreach (Process process in Process.GetProcessesByName(name))
                {
                    try
                    {
                        if (process.Id == self) continue;
                        string file = process.MainModule.FileName;
                        if (file.StartsWith(installDir + "\\", StringComparison.OrdinalIgnoreCase))
                        {
                            process.Kill();
                            process.WaitForExit(5000);
                        }
                    }
                    catch (Exception)
                    {
                        // Process exited meanwhile or belongs to another user: ignore.
                    }
                }
            }
        }

        public static void CreateShortcut(string shortcutPath, string target, string arguments, string description)
        {
            Type shellType = Type.GetTypeFromProgID("WScript.Shell");
            object shell = Activator.CreateInstance(shellType);
            object link = shellType.InvokeMember("CreateShortcut", BindingFlags.InvokeMethod, null, shell, new object[] { shortcutPath });
            Type linkType = link.GetType();
            linkType.InvokeMember("TargetPath", BindingFlags.SetProperty, null, link, new object[] { target });
            linkType.InvokeMember("Arguments", BindingFlags.SetProperty, null, link, new object[] { arguments });
            linkType.InvokeMember("WorkingDirectory", BindingFlags.SetProperty, null, link, new object[] { Path.GetDirectoryName(target) });
            linkType.InvokeMember("Description", BindingFlags.SetProperty, null, link, new object[] { description });
            linkType.InvokeMember("IconLocation", BindingFlags.SetProperty, null, link, new object[] { target + ",0" });
            linkType.InvokeMember("Save", BindingFlags.InvokeMethod, null, link, null);
        }

        public static void RemoveShortcuts()
        {
            TryDeleteFile(StartMenuShortcut);
            TryDeleteFile(DesktopShortcut);
        }

        /// <summary>Entry in Settings → Apps so the app can be uninstalled like any other.</summary>
        public static void WriteUninstallEntry(string installDir, string version, long sizeKb)
        {
            string exe = Path.Combine(installDir, ExeName);
            using (RegistryKey key = Registry.CurrentUser.CreateSubKey(UninstallKey))
            {
                key.SetValue("DisplayName", AppName);
                key.SetValue("DisplayVersion", version);
                key.SetValue("Publisher", AppName);
                key.SetValue("DisplayIcon", exe + ",0");
                key.SetValue("InstallLocation", installDir);
                key.SetValue("UninstallString", "\"" + exe + "\" --uninstall");
                key.SetValue("QuietUninstallString", "\"" + exe + "\" --uninstall --silent");
                key.SetValue("InstallDate", DateTime.Now.ToString("yyyyMMdd"));
                key.SetValue("EstimatedSize", (int)Math.Min(int.MaxValue, sizeKb), RegistryValueKind.DWord);
                key.SetValue("NoModify", 1, RegistryValueKind.DWord);
                key.SetValue("NoRepair", 1, RegistryValueKind.DWord);
            }
        }

        public static string InstalledVersion()
        {
            using (RegistryKey key = Registry.CurrentUser.OpenSubKey(UninstallKey))
            {
                return key == null ? null : key.GetValue("DisplayVersion") as string;
            }
        }

        public static void RemoveUninstallEntry()
        {
            try { Registry.CurrentUser.DeleteSubKeyTree(UninstallKey); }
            catch (Exception) { }
        }

        public static void TryDeleteFile(string path)
        {
            try { if (File.Exists(path)) File.Delete(path); }
            catch (Exception) { }
        }

        public static void TryDeleteDirectory(string path)
        {
            for (int attempt = 0; attempt < 5; attempt++)
            {
                try
                {
                    if (Directory.Exists(path)) Directory.Delete(path, true);
                    return;
                }
                catch (PathTooLongException)
                {
                    break; // retrying will not help; use the long-path delete below
                }
                catch (Exception)
                {
                    System.Threading.Thread.Sleep(400); // files may still be locked by a stopping process
                }
            }
            if (Directory.Exists(path)) DeleteLongPathDirectory(path);
        }

        /// <summary>
        /// Deletes a folder that contains paths longer than 260 characters (which .NET Framework
        /// cannot delete), using cmd's rd with the \\?\ long-path prefix.
        /// </summary>
        public static void DeleteLongPathDirectory(string path)
        {
            try
            {
                ProcessStartInfo info = new ProcessStartInfo("cmd.exe", "/c rd /s /q \"" + LongPath(path) + "\"");
                info.CreateNoWindow = true;
                info.UseShellExecute = false;
                info.WorkingDirectory = Path.GetTempPath();
                using (Process process = Process.Start(info))
                {
                    process.WaitForExit(60000);
                }
            }
            catch (Exception) { }
        }

        /// <summary>"C:\x" -> "\\?\C:\x" (long-path form for Win32 tools).</summary>
        public static string LongPath(string path)
        {
            string full = Path.GetFullPath(path);
            return full.StartsWith(@"\\?\") ? full : @"\\?\" + full;
        }
    }
}
