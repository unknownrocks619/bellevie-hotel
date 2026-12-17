using System;
using System.Collections.Generic;
using System.ComponentModel;
using System.Diagnostics;
using System.IO;
using System.Reflection;
using System.Security.Principal;
using System.Text;
using System.Threading;

namespace DoorCardsReader
{
    /// <summary>Elevation helpers: --install, --uninstall and the setup screen on the default folder need administrator rights.</summary>
    internal static class Elevation
    {
        public static bool IsAdmin()
        {
            try
            {
                using (WindowsIdentity id = WindowsIdentity.GetCurrent())
                {
                    return new WindowsPrincipal(id).IsInRole(WindowsBuiltInRole.Administrator);
                }
            }
            catch (Exception)
            {
                return false;
            }
        }

        public static string QuoteArg(string a)
        {
            if (a.Length > 0 && a.IndexOfAny(new char[] { ' ', '\t', '"' }) < 0) return a;
            StringBuilder sb = new StringBuilder("\"");
            int slashes = 0;
            foreach (char c in a)
            {
                if (c == '\\') { slashes++; continue; }
                if (c == '"') { sb.Append('\\', slashes * 2 + 1).Append('"'); slashes = 0; continue; }
                sb.Append('\\', slashes).Append(c);
                slashes = 0;
            }
            sb.Append('\\', slashes * 2).Append('"');
            return sb.ToString();
        }

        /// <summary>
        /// Starts this same exe again with the "run as administrator" prompt and waits for it.
        /// For command-line modes the elevated copy copies its console text into a file, which is printed here afterwards.
        /// </summary>
        public static int Relaunch(string[] args, bool captureOutput)
        {
            string outFile = null;
            List<string> list = new List<string>();
            foreach (string a in args) list.Add(QuoteArg(a));
            list.Add("--elevated");     // so the elevated copy never asks for elevation again
            if (captureOutput)
            {
                outFile = Path.Combine(Path.GetTempPath(), "doorcards-elevated-" + Guid.NewGuid().ToString("N") + ".txt");
                list.Add("--elevated-out");
                list.Add(QuoteArg(outFile));
            }
            ProcessStartInfo psi = new ProcessStartInfo(ServiceInstaller.ExePath, string.Join(" ", list.ToArray()));
            psi.UseShellExecute = true;
            psi.Verb = "runas";
            psi.WorkingDirectory = Path.GetDirectoryName(ServiceInstaller.ExePath);
            int code;
            try
            {
                using (Process p = Process.Start(psi))
                {
                    p.WaitForExit();
                    code = p.ExitCode;
                }
            }
            catch (Win32Exception)
            {
                Out.Line("Administrator permission was not given, so nothing was changed.");
                return 5;
            }
            if (outFile != null)
            {
                try
                {
                    if (File.Exists(outFile))
                    {
                        Out.Line(File.ReadAllText(outFile, Encoding.UTF8).TrimEnd());
                        File.Delete(outFile);
                    }
                }
                catch (Exception) { }
            }
            return code;
        }
    }

    /// <summary>Creates and removes the "DoorCardsReader" Windows service with sc.exe (runs as LocalSystem, starts automatically).</summary>
    internal static class ServiceInstaller
    {
        public static string ExePath
        {
            get { return Assembly.GetExecutingAssembly().Location; }
        }

        /// <summary>The service command line: the exe, plus --config-dir when the settings folder is not the default.</summary>
        public static string BinPathValue()
        {
            StringBuilder sb = new StringBuilder();
            sb.Append('"').Append(ExePath).Append('"');
            if (!ConfigStore.IsDefaultDir) sb.Append(" --config-dir \"").Append(ConfigStore.Dir.TrimEnd('\\')).Append('"');
            return sb.ToString();
        }

        private static string BinPathArg()
        {
            // sc.exe wants: binPath= "\"C:\path\exe\" --config-dir \"D:\x\""
            return "\"" + BinPathValue().Replace("\"", "\\\"") + "\"";
        }

        public static string ScPath
        {
            get { return Path.Combine(Environment.SystemDirectory, "sc.exe"); }
        }

        private static int Sc(string args, bool dryRun, bool quiet, out string output)
        {
            output = "";
            if (dryRun)
            {
                Out.Line("  sc.exe " + args);
                return 0;
            }
            ProcessStartInfo psi = new ProcessStartInfo(ScPath, args);
            psi.UseShellExecute = false;
            psi.RedirectStandardOutput = true;
            psi.RedirectStandardError = true;
            psi.CreateNoWindow = true;
            using (Process p = Process.Start(psi))
            {
                string o = p.StandardOutput.ReadToEnd() + p.StandardError.ReadToEnd();
                p.WaitForExit();
                output = o.Trim();
                if (!quiet)
                {
                    Out.Line("  sc.exe " + args + "  -> exit " + p.ExitCode);
                    if (output.Length > 0 && p.ExitCode != 0) Out.Line("    " + output.Replace("\r\n", " ").Replace("\n", " "));
                }
                return p.ExitCode;
            }
        }

        private static bool Exists()
        {
            string o;
            return Sc("query " + App.ServiceName, false, true, out o) == 0;
        }

        private static bool WaitForState(string state, int seconds)
        {
            DateTime end = DateTime.UtcNow.AddSeconds(seconds);
            while (DateTime.UtcNow < end)
            {
                string o;
                Sc("query " + App.ServiceName, false, true, out o);
                if (o.IndexOf(state, StringComparison.OrdinalIgnoreCase) >= 0) return true;
                Thread.Sleep(500);
            }
            return false;
        }

        public static int Install(bool dryRun)
        {
            string name = App.ServiceName;
            string bin = BinPathArg();
            string create = "create " + name + " binPath= " + bin + " start= auto DisplayName= \"" + App.DisplayName + "\" obj= LocalSystem";
            string config = "config " + name + " binPath= " + bin + " start= auto DisplayName= \"" + App.DisplayName + "\" obj= LocalSystem";
            string description = "description " + name + " \"" + App.Description + "\"";
            string failure = "failure " + name + " reset= 86400 actions= restart/60000/restart/60000/restart/60000";
            string start = "start " + name;
            string o;

            if (dryRun)
            {
                Out.Line("Dry run: nothing is changed. These sc.exe commands would be run (as administrator):");
                Sc(create, true, false, out o);
                Out.Line("  (if the service already exists it is stopped and 'sc.exe config' is used instead of 'create'; the settings are kept)");
                Sc(description, true, false, out o);
                Sc(failure, true, false, out o);
                Sc(start, true, false, out o);
                return 0;
            }

            if (!Elevation.IsAdmin())
            {
                Out.Line("Installing the service needs administrator rights.");
                return 5;
            }
            if (!File.Exists(ExePath))
            {
                Out.Line("The program file was not found: " + ExePath);
                return 1;
            }

            bool exists = Exists();
            int rc;
            if (exists)
            {
                Out.Line("The service already exists: updating it.");
                Sc("stop " + name, false, true, out o);
                WaitForState("STOPPED", 15);
                rc = Sc(config, false, false, out o);
            }
            else
            {
                rc = Sc(create, false, false, out o);
            }
            if (rc != 0)
            {
                Out.Line("Could not " + (exists ? "update" : "create") + " the service. " + o);
                return 1;
            }
            Sc(description, false, false, out o);
            Sc(failure, false, false, out o);
            rc = Sc(start, false, false, out o);
            if (rc != 0)
            {
                Out.Line("The service was created but could not be started. " + o);
                return 1;
            }
            if (WaitForState("RUNNING", 10)) Out.Line("The service \"" + App.DisplayName + "\" is installed and running.");
            else Out.Line("The service was installed and started, but is not reported as running yet. Check the log: " + Log.CurrentFile);
            return 0;
        }

        public static int Uninstall(bool dryRun)
        {
            string name = App.ServiceName;
            if (dryRun)
            {
                string o0;
                Out.Line("Dry run: nothing is changed. These sc.exe commands would be run (as administrator):");
                Sc("stop " + name, true, false, out o0);
                Sc("delete " + name, true, false, out o0);
                return 0;
            }
            if (!Elevation.IsAdmin())
            {
                Out.Line("Removing the service needs administrator rights.");
                return 5;
            }
            string o;
            if (!Exists())
            {
                Out.Line("The service is not installed. Nothing to remove.");
                return 0;
            }
            Sc("stop " + name, false, true, out o);
            WaitForState("STOPPED", 15);
            int rc = Sc("delete " + name, false, false, out o);
            if (rc != 0)
            {
                Out.Line("Could not remove the service. " + o);
                return 1;
            }
            Out.Line("The service was removed. The saved settings and the log were left in " + ConfigStore.Dir + " (delete that folder to remove them too).");
            return 0;
        }
    }
}
