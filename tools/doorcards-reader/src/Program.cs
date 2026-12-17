using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.IO;
using System.Reflection;
using System.ServiceProcess;
using System.Text;
using System.Windows.Forms;

[assembly: AssemblyTitle("Door Cards Reader")]
[assembly: AssemblyDescription("Reads BTLock key-card records (read only) and reports them to the hotel system")]
[assembly: AssemblyProduct("Door Cards Reader")]
[assembly: AssemblyCompany("Hotel")]
[assembly: AssemblyVersion("1.0.0.0")]
[assembly: AssemblyFileVersion("1.0.0.0")]

namespace DoorCardsReader
{
    internal enum Mode
    {
        None, Service, Setup, Once, SelfTest, Install, Uninstall, SaveConfig, SetupSnapshot, Help
    }

    internal class UsageException : Exception
    {
        public UsageException(string message) : base(message) { }
    }

    internal class Options
    {
        public Mode Mode = Mode.None;
        public string ConfigDir;
        public bool DryRun;
        public bool Elevated;
        public string DumpFile;
        public string ServerUrl;
        public string DbPath;
        public string ElevatedOut;
        public string SnapshotFile;

        private void SetMode(Mode m)
        {
            if (Mode != Mode.None && Mode != m) throw new UsageException("Use only one of --setup, --once, --selftest, --install, --uninstall, --save-config.");
            Mode = m;
        }

        public static Options Parse(string[] args)
        {
            Options o = new Options();
            for (int i = 0; i < args.Length; i++)
            {
                string a = args[i];
                string value = null;
                int eq = a.IndexOf('=');
                if (a.StartsWith("--") && eq > 0)
                {
                    value = a.Substring(eq + 1);
                    a = a.Substring(0, eq);
                }
                switch (a.ToLowerInvariant())
                {
                    case "--setup": o.SetMode(Mode.Setup); break;
                    case "--once": o.SetMode(Mode.Once); break;
                    case "--selftest": o.SetMode(Mode.SelfTest); break;
                    case "--install": o.SetMode(Mode.Install); break;
                    case "--uninstall": o.SetMode(Mode.Uninstall); break;
                    case "--save-config": o.SetMode(Mode.SaveConfig); break;
                    case "--setup-snapshot": o.SetMode(Mode.SetupSnapshot); o.SnapshotFile = value ?? Next(args, ref i, a); break;
                    case "--help":
                    case "-h":
                    case "/?": o.SetMode(Mode.Help); break;
                    case "--dry-run": o.DryRun = true; break;
                    case "--elevated": o.Elevated = true; break;
                    case "--config-dir": o.ConfigDir = value ?? Next(args, ref i, a); break;
                    case "--dump": o.DumpFile = value ?? Next(args, ref i, a); break;
                    case "--server": o.ServerUrl = value ?? Next(args, ref i, a); break;
                    case "--db": o.DbPath = value ?? Next(args, ref i, a); break;
                    case "--elevated-out": o.ElevatedOut = value ?? Next(args, ref i, a); o.Elevated = true; break;
                    default: throw new UsageException("Unknown option: " + args[i]);
                }
            }
            if (o.DryRun && o.Mode != Mode.Install && o.Mode != Mode.Uninstall) throw new UsageException("--dry-run goes together with --install or --uninstall.");
            if (o.DumpFile != null && o.Mode != Mode.Once) throw new UsageException("--dump goes together with --once.");
            return o;
        }

        private static string Next(string[] args, ref int i, string name)
        {
            if (i + 1 >= args.Length) throw new UsageException(name + " needs a value.");
            i++;
            return args[i];
        }
    }

    internal static class Program
    {
        private static string Usage()
        {
            StringBuilder sb = new StringBuilder();
            sb.AppendLine("Door Cards Reader " + App.Version + " - reads BTLock (read only) and reports to the hotel system.");
            sb.AppendLine();
            sb.AppendLine("  DoorCardsReader.exe                 open the setup screen (the Windows service starts it with no window)");
            sb.AppendLine("  DoorCardsReader.exe --setup         open the setup screen");
            sb.AppendLine("  DoorCardsReader.exe --once          read the database once and send it; exit code 0 ok, 1 database problem,");
            sb.AppendLine("                                      2 server problem, 3 settings problem");
            sb.AppendLine("       --once --dump <file>           write the data that would be sent to a file instead of sending it");
            sb.AppendLine("  DoorCardsReader.exe --install       install and start the Windows service (administrator)");
            sb.AppendLine("  DoorCardsReader.exe --uninstall     stop and remove the Windows service (administrator)");
            sb.AppendLine("       --install|--uninstall --dry-run   only show the sc.exe commands");
            sb.AppendLine("  DoorCardsReader.exe --selftest      run the built-in checks");
            sb.AppendLine("  DoorCardsReader.exe --save-config --server <https-url> --db <file>");
            sb.AppendLine("                                      save settings without the screen; the token is read from the environment");
            sb.AppendLine("                                      variable DOORCARDS_TOKEN and the optional database password from DOORCARDS_DB_PASSWORD");
            sb.AppendLine();
            sb.AppendLine("  --config-dir <folder>               where config.dat and logs\\ live (default C:\\ProgramData\\DoorCardsReader,");
            sb.AppendLine("                                      or the environment variable DOORCARDS_CONFIG_DIR)");
            sb.AppendLine();
            sb.AppendLine("From a command prompt use:  start /wait DoorCardsReader.exe --once");
            return sb.ToString().TrimEnd();
        }

        [STAThread]
        private static int Main(string[] args)
        {
            Options o;
            try
            {
                o = Options.Parse(args);
                ConfigStore.SetDir(o.ConfigDir);
            }
            catch (UsageException ex)
            {
                Out.Init(null);
                Out.Line(ex.Message);
                Out.Line("");
                Out.Line(Usage());
                return 64;
            }
            catch (ArgumentException ex)
            {
                Out.Init(null);
                Out.Line("The settings folder is not a valid path: " + Log.Short(ex));
                return 64;
            }
            catch (NotSupportedException ex)
            {
                Out.Init(null);
                Out.Line("The settings folder is not a valid path: " + Log.Short(ex));
                return 64;
            }

            if (o.Mode == Mode.None) o.Mode = Environment.UserInteractive ? Mode.Setup : Mode.Service;

            bool commandLine = o.Mode == Mode.Once || o.Mode == Mode.SelfTest || o.Mode == Mode.Install || o.Mode == Mode.Uninstall
                || o.Mode == Mode.SaveConfig || o.Mode == Mode.Help;
            if (commandLine) Out.Init(o.ElevatedOut);

            AppDomain.CurrentDomain.UnhandledException += delegate(object s, UnhandledExceptionEventArgs e)
            {
                Exception ex = e.ExceptionObject as Exception;
                Log.Error("Unhandled problem: " + (ex == null ? "unknown" : Log.Short(ex)));
            };

            try
            {
                switch (o.Mode)
                {
                    case Mode.Help:
                        Out.Line(Usage());
                        return 0;

                    case Mode.Service:
                        ServiceBase.Run(new ReaderService());
                        return 0;

                    case Mode.Setup:
                        if (ConfigStore.IsDefaultDir && !o.Elevated && !Elevation.IsAdmin())
                            return Elevation.Relaunch(args, false);
                        Application.EnableVisualStyles();
                        Application.SetCompatibleTextRenderingDefault(false);
                        Application.ThreadException += delegate(object s, System.Threading.ThreadExceptionEventArgs e)
                        {
                            Log.Error("Setup screen problem: " + Log.Short(e.Exception));
                            MessageBox.Show("Something went wrong: " + Log.Short(e.Exception), "Door Cards Reader", MessageBoxButtons.OK, MessageBoxIcon.Warning);
                        };
                        Application.Run(new SetupForm());
                        return 0;

                    case Mode.SetupSnapshot:
                        Application.EnableVisualStyles();
                        Application.SetCompatibleTextRenderingDefault(false);
                        using (SetupForm f = new SetupForm()) f.RenderTo(o.SnapshotFile, true);
                        return 0;

                    case Mode.Once:
                        return RunOnce(o);

                    case Mode.SelfTest:
                        return SelfTest.Run();

                    case Mode.SaveConfig:
                        return SaveConfigCommand(o);

                    case Mode.Install:
                        if (!o.DryRun && !o.Elevated && !Elevation.IsAdmin()) return Elevation.Relaunch(args, true);
                        return ServiceInstaller.Install(o.DryRun);

                    case Mode.Uninstall:
                        if (!o.DryRun && !o.Elevated && !Elevation.IsAdmin()) return Elevation.Relaunch(args, true);
                        return ServiceInstaller.Uninstall(o.DryRun);
                }
                return 0;
            }
            catch (Exception ex)
            {
                Log.Error("Fatal problem: " + Log.Short(ex));
                if (commandLine) Out.Line("Unexpected problem: " + Log.Short(ex));
                return 1;
            }
        }

        // ---- --once ----------------------------------------------------------------------------------------

        private static int RunOnce(Options o)
        {
            bool dump = !string.IsNullOrEmpty(o.DumpFile);
            AppConfig cfg;
            try
            {
                cfg = ConfigStore.Load();
            }
            catch (ConfigException ex)
            {
                Out.Line("Settings problem: " + ex.Message);
                return 3;
            }
            List<string> problems = cfg.Problems(!dump);
            if (problems.Count > 0)
            {
                foreach (string p in problems) Out.Line("Settings problem: " + p);
                return 3;
            }

            Out.Line("Door Cards Reader " + App.Version + " - one poll");
            Out.Line("Settings folder: " + ConfigStore.Dir);
            Out.Line("Database: " + cfg.DbPath + "  (password: " + (cfg.DbPassword.Length > 0 ? "***" : "none") + ")");
            if (!dump) Out.Line("Server: " + cfg.ServerUrl + "  (token: ***)");

            PollLoop loop = new PollLoop(cfg, null);
            if (dump) loop.DumpPath = Path.GetFullPath(o.DumpFile);
            CycleResult r = loop.RunCycle(true);

            if (r.ExitCode != 1)
            {
                Out.Line("Doors: " + r.Doors);
                Out.Line("Cards: " + r.Cards + " (inside the last " + App.WindowDays + " days or later; " + r.RowsRead + " rows read in all)");
                Out.Line("Payload: " + r.Bytes + " bytes" + (r.Requests > 0 ? " in " + r.Requests + " request(s)" : ""));
            }
            Out.Line("Result: " + r.Outcome);
            Out.Line("Exit code: " + r.ExitCode);
            return r.ExitCode;
        }

        // ---- --save-config -----------------------------------------------------------------------------------

        private static int SaveConfigCommand(Options o)
        {
            if (ConfigStore.IsDefaultDir && !Elevation.IsAdmin())
            {
                Out.Line("Saving into " + ConfigStore.Dir + " needs administrator rights. Open an administrator command prompt, or use --config-dir.");
                return 5;
            }
            AppConfig c = new AppConfig();
            string err;
            c.ServerUrl = ServerClient.NormalizeBase(o.ServerUrl, out err);
            if (c.ServerUrl == null)
            {
                Out.Line("Settings problem: " + err);
                return 3;
            }
            c.Token = Environment.GetEnvironmentVariable("DOORCARDS_TOKEN") ?? "";
            c.DbPassword = Environment.GetEnvironmentVariable("DOORCARDS_DB_PASSWORD") ?? "";
            c.DbPath = o.DbPath ?? "";
            c.DbType = "access";
            List<string> problems = c.Problems(true);
            if (problems.Count > 0)
            {
                foreach (string p in problems) Out.Line("Settings problem: " + p + (p.StartsWith("No device token") ? " Set the environment variable DOORCARDS_TOKEN." : ""));
                return 3;
            }
            c.DbPath = Path.GetFullPath(c.DbPath);
            ConfigStore.Save(c);
            Out.Line("Settings saved to " + ConfigStore.FilePath + "  (token: ***, database password: " + (c.DbPassword.Length > 0 ? "***" : "none") + ")");
            return 0;
        }
    }
}
