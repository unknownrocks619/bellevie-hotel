using System;
using System.Collections.Generic;
using System.IO;
using System.Runtime.InteropServices;
using System.Text;

namespace DoorCardsReader
{
    /// <summary>Constants shared by every part of the program.</summary>
    internal static class App
    {
        public const string Version = "1.0.0";
        public const string ServiceName = "DoorCardsReader";
        public const string DisplayName = "Door Cards Reader";
        public const string Description = "Reads BTLock key-card records (read only) and reports them to the hotel system";
        public const int WindowDays = 60;
        public const int MaxCardsPerRequest = 2000;
        public const int DefaultIntervalSeconds = 60;
        public const int PingEverySeconds = 30 * 60;
        public const int HeartbeatEverySeconds = 5 * 60;
        public const int ErrorReportEverySeconds = 5 * 60;
        public const int AuthRetryEverySeconds = 5 * 60;
    }

    /// <summary>
    /// Console output for the command-line modes. The exe is a Windows (winexe) program, so it attaches to the console
    /// of whoever started it. When it was relaunched elevated, the text is also copied to a file the parent prints.
    /// </summary>
    internal static class Out
    {
        [DllImport("kernel32.dll", SetLastError = true)]
        private static extern bool AttachConsole(int processId);

        private static readonly object sync = new object();
        private static bool ready;
        private static string teeFile;
        private static readonly StringBuilder all = new StringBuilder();

        public static void Init(string teeToFile)
        {
            teeFile = teeToFile;
            if (ready) return;
            ready = true;
            try { AttachConsole(-1); } catch { }
        }

        public static string Everything
        {
            get { lock (sync) { return all.ToString(); } }
        }

        public static void Line(string text)
        {
            if (text == null) text = "";
            lock (sync)
            {
                all.AppendLine(text);
                try
                {
                    Console.Out.WriteLine(text);
                    Console.Out.Flush();
                }
                catch { }
                if (!string.IsNullOrEmpty(teeFile))
                {
                    try { File.AppendAllText(teeFile, text + Environment.NewLine, Encoding.UTF8); } catch { }
                }
            }
        }
    }

    /// <summary>
    /// The log file: <config dir>\logs\reader.log, rotating at 1 MB, 5 files in total (reader.log and reader.1.log to reader.4.log).
    /// It holds timestamps, counts and short error messages only. Anything registered as a secret is replaced by *** before writing.
    /// </summary>
    internal static class Log
    {
        private const long MaxBytes = 1024 * 1024;
        private const int Files = 5;
        private static readonly object sync = new object();
        private static readonly List<string> secrets = new List<string>();

        public static string Dir
        {
            get { return Path.Combine(ConfigStore.Dir, "logs"); }
        }

        public static string CurrentFile
        {
            get { return Path.Combine(Dir, "reader.log"); }
        }

        public static void AddSecret(string value)
        {
            if (string.IsNullOrEmpty(value) || value.Length < 3) return;
            lock (sync)
            {
                if (!secrets.Contains(value)) secrets.Add(value);
            }
        }

        public static void ClearSecrets()
        {
            lock (sync) { secrets.Clear(); }
        }

        /// <summary>Replaces every registered secret in the text by ***.</summary>
        public static string Scrub(string text)
        {
            if (string.IsNullOrEmpty(text)) return text;
            lock (sync)
            {
                foreach (string s in secrets)
                {
                    if (text.IndexOf(s, StringComparison.Ordinal) >= 0) text = text.Replace(s, "***");
                }
            }
            return text;
        }

        public static string Short(Exception ex)
        {
            if (ex == null) return "";
            string m = ex.Message ?? ex.GetType().Name;
            return Short(m);
        }

        public static string Short(string m)
        {
            if (m == null) return "";
            m = Scrub(m);
            StringBuilder sb = new StringBuilder();
            bool space = false;
            foreach (char c in m)
            {
                if (c == '\r' || c == '\n' || c == '\t' || c == ' ')
                {
                    if (!space) sb.Append(' ');
                    space = true;
                }
                else if (c < 32)
                {
                    // drop control characters
                }
                else
                {
                    sb.Append(c);
                    space = false;
                }
            }
            string r = sb.ToString().Trim();
            if (r.Length > 300) r = r.Substring(0, 297) + "...";
            return r;
        }

        public static void Info(string message) { Write("INFO", message); }
        public static void Warn(string message) { Write("WARN", message); }
        public static void Error(string message) { Write("ERROR", message); }

        private static void Write(string level, string message)
        {
            string text = Short(message);
            string line = DateTime.Now.ToString("yyyy-MM-dd HH:mm:ss", System.Globalization.CultureInfo.InvariantCulture)
                + " [" + level + "] " + text;
            lock (sync)
            {
                try
                {
                    Directory.CreateDirectory(Dir);
                    Rotate();
                    File.AppendAllText(CurrentFile, line + Environment.NewLine, Encoding.UTF8);
                }
                catch
                {
                    // A log that cannot be written must never stop the service.
                }
            }
        }

        private static void Rotate()
        {
            FileInfo fi = new FileInfo(CurrentFile);
            if (!fi.Exists || fi.Length < MaxBytes) return;
            string oldest = Path.Combine(Dir, "reader." + (Files - 1) + ".log");
            if (File.Exists(oldest)) File.Delete(oldest);
            for (int i = Files - 2; i >= 1; i--)
            {
                string from = Path.Combine(Dir, "reader." + i + ".log");
                string to = Path.Combine(Dir, "reader." + (i + 1) + ".log");
                if (File.Exists(from)) File.Move(from, to);
            }
            File.Move(CurrentFile, Path.Combine(Dir, "reader.1.log"));
        }
    }
}
