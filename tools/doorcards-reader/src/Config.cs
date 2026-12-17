using System;
using System.Collections.Generic;
using System.IO;
using System.Security.AccessControl;
using System.Security.Cryptography;
using System.Security.Principal;
using System.Text;
using System.Web.Script.Serialization;

namespace DoorCardsReader
{
    internal class ConfigException : Exception
    {
        public ConfigException(string message) : base(message) { }
    }

    /// <summary>What the manager typed in the setup screen. Stored only inside the DPAPI-encrypted config file.</summary>
    internal class AppConfig
    {
        public string ServerUrl = "";
        public string Token = "";
        public string DbType = "access";
        public string DbPath = "";
        public string DbPassword = "";

        public AppConfig Clone()
        {
            AppConfig c = new AppConfig();
            c.ServerUrl = ServerUrl;
            c.Token = Token;
            c.DbType = DbType;
            c.DbPath = DbPath;
            c.DbPassword = DbPassword;
            return c;
        }

        /// <summary>Tells the log scrubber about the secrets so they can never appear in the log.</summary>
        public void RegisterSecrets()
        {
            Log.AddSecret(Token);
            Log.AddSecret(DbPassword);
        }

        public DbSettings ToDbSettings()
        {
            DbSettings s = new DbSettings();
            s.Path = DbPath;
            s.Password = DbPassword;
            return s;
        }

        /// <summary>Returns a list of problems that stop the program from working (empty list = fine).</summary>
        public List<string> Problems(bool needServer)
        {
            List<string> p = new List<string>();
            if (needServer)
            {
                string err;
                if (string.IsNullOrEmpty(ServerClient.NormalizeBase(ServerUrl, out err))) p.Add(err);
                if (string.IsNullOrEmpty(Token)) p.Add("No device token is saved.");
            }
            if (!string.Equals(DbType, "access", StringComparison.OrdinalIgnoreCase)) p.Add("The database type '" + DbType + "' is not supported yet (only Access files).");
            if (string.IsNullOrEmpty(DbPath)) p.Add("No database file is chosen.");
            return p;
        }
    }

    /// <summary>
    /// Reads and writes <config dir>\config.dat. The whole file is the settings as JSON, encrypted with DPAPI
    /// (machine scope, so the Windows service running as LocalSystem and the setup screen run by a manager can both read it,
    /// but a copy of the file is useless on any other PC).
    /// </summary>
    internal static class ConfigStore
    {
        private static readonly byte[] Magic = new byte[] { (byte)'D', (byte)'C', (byte)'R', (byte)'1' };
        // Application-specific entropy: a different program (or a different file format) cannot decrypt our file by accident.
        private static readonly byte[] Entropy = Encoding.ASCII.GetBytes("DoorCardsReader|config|v1|8c41f0d2-bellevie");

        private static string dirOverride;

        public static string DefaultDir
        {
            get { return Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData), "DoorCardsReader"); }
        }

        /// <summary>The config folder: --config-dir, else the environment variable DOORCARDS_CONFIG_DIR, else the default.</summary>
        public static string Dir
        {
            get
            {
                if (!string.IsNullOrEmpty(dirOverride)) return dirOverride;
                string env = Environment.GetEnvironmentVariable("DOORCARDS_CONFIG_DIR");
                if (!string.IsNullOrEmpty(env)) return Path.GetFullPath(env);
                return DefaultDir;
            }
        }

        public static void SetDir(string dir)
        {
            dirOverride = string.IsNullOrEmpty(dir) ? null : Path.GetFullPath(dir);
        }

        public static bool IsDefaultDir
        {
            get { return string.Equals(Dir.TrimEnd('\\'), DefaultDir.TrimEnd('\\'), StringComparison.OrdinalIgnoreCase); }
        }

        public static string FilePath
        {
            get { return Path.Combine(Dir, "config.dat"); }
        }

        public static bool Exists()
        {
            return File.Exists(FilePath);
        }

        // ---- DPAPI --------------------------------------------------------------------------------------

        public static byte[] Protect(byte[] plain)
        {
            return ProtectedData.Protect(plain, Entropy, DataProtectionScope.LocalMachine);
        }

        public static byte[] Unprotect(byte[] blob)
        {
            return ProtectedData.Unprotect(blob, Entropy, DataProtectionScope.LocalMachine);
        }

        // ---- file format: "DCR1" + DPAPI blob of the JSON -------------------------------------------------

        public static byte[] Pack(AppConfig c)
        {
            Dictionary<string, object> d = new Dictionary<string, object>();
            d["server_url"] = c.ServerUrl;
            d["token"] = c.Token;
            d["db_type"] = c.DbType;
            d["db_path"] = c.DbPath;
            d["db_password"] = c.DbPassword;
            d["saved_utc"] = DateTime.UtcNow.ToString("yyyy-MM-ddTHH:mm:ssZ", System.Globalization.CultureInfo.InvariantCulture);
            JavaScriptSerializer js = new JavaScriptSerializer();
            byte[] blob = Protect(Encoding.UTF8.GetBytes(js.Serialize(d)));
            byte[] file = new byte[Magic.Length + blob.Length];
            Buffer.BlockCopy(Magic, 0, file, 0, Magic.Length);
            Buffer.BlockCopy(blob, 0, file, Magic.Length, blob.Length);
            return file;
        }

        public static AppConfig Unpack(byte[] file)
        {
            if (file == null || file.Length <= Magic.Length) throw new ConfigException("The saved settings file is empty or damaged. Run the setup screen again.");
            for (int i = 0; i < Magic.Length; i++)
            {
                if (file[i] != Magic[i]) throw new ConfigException("The saved settings file is not in the expected format. Run the setup screen again.");
            }
            byte[] blob = new byte[file.Length - Magic.Length];
            Buffer.BlockCopy(file, Magic.Length, blob, 0, blob.Length);
            byte[] plain;
            try
            {
                plain = Unprotect(blob);
            }
            catch (CryptographicException)
            {
                throw new ConfigException("The saved settings cannot be decrypted (the file is damaged, or it was saved on another PC). Run the setup screen again.");
            }
            Dictionary<string, object> d;
            try
            {
                d = new JavaScriptSerializer().DeserializeObject(Encoding.UTF8.GetString(plain)) as Dictionary<string, object>;
            }
            catch (Exception)
            {
                d = null;
            }
            if (d == null) throw new ConfigException("The saved settings are damaged. Run the setup screen again.");
            AppConfig c = new AppConfig();
            c.ServerUrl = Str(d, "server_url");
            c.Token = Str(d, "token");
            c.DbType = Str(d, "db_type");
            if (c.DbType.Length == 0) c.DbType = "access";
            c.DbPath = Str(d, "db_path");
            c.DbPassword = Str(d, "db_password");
            return c;
        }

        private static string Str(Dictionary<string, object> d, string key)
        {
            object v;
            if (d.TryGetValue(key, out v) && v != null) return Convert.ToString(v, System.Globalization.CultureInfo.InvariantCulture);
            return "";
        }

        // ---- load / save ----------------------------------------------------------------------------------

        public static AppConfig Load()
        {
            string path = FilePath;
            if (!File.Exists(path)) throw new ConfigException("No settings are saved yet (" + path + "). Run the setup screen first.");
            byte[] file;
            try
            {
                file = File.ReadAllBytes(path);
            }
            catch (Exception ex)
            {
                throw new ConfigException("The saved settings file cannot be read: " + Log.Short(ex));
            }
            AppConfig c = Unpack(file);
            c.RegisterSecrets();
            return c;
        }

        public static void Save(AppConfig c)
        {
            Directory.CreateDirectory(Dir);
            byte[] file = Pack(c);
            string path = FilePath;
            string tmp = path + ".tmp";
            File.WriteAllBytes(tmp, file);
            if (IsDefaultDir) TryHarden(tmp, false);
            if (File.Exists(path)) File.Replace(tmp, path, null);
            else File.Move(tmp, path);
            if (IsDefaultDir) TryHarden(path, false);
            c.RegisterSecrets();
        }

        public static DateTime LastWriteUtc()
        {
            try { return File.Exists(FilePath) ? File.GetLastWriteTimeUtc(FilePath) : DateTime.MinValue; }
            catch { return DateTime.MinValue; }
        }

        private static void TryHarden(string path, bool includeCurrentUser)
        {
            try { Harden(path, includeCurrentUser); }
            catch (Exception ex) { Log.Warn("Could not restrict access to the settings file: " + Log.Short(ex)); }
        }

        /// <summary>Only SYSTEM and Administrators (and optionally the current user) may open the file.</summary>
        public static void Harden(string path, bool includeCurrentUser)
        {
            FileSecurity sec = new FileSecurity();
            sec.SetAccessRuleProtection(true, false);
            sec.AddAccessRule(new FileSystemAccessRule(new SecurityIdentifier(WellKnownSidType.LocalSystemSid, null), FileSystemRights.FullControl, AccessControlType.Allow));
            sec.AddAccessRule(new FileSystemAccessRule(new SecurityIdentifier(WellKnownSidType.BuiltinAdministratorsSid, null), FileSystemRights.FullControl, AccessControlType.Allow));
            if (includeCurrentUser)
            {
                sec.AddAccessRule(new FileSystemAccessRule(WindowsIdentity.GetCurrent().User, FileSystemRights.FullControl, AccessControlType.Allow));
            }
            File.SetAccessControl(path, sec);
        }
    }
}
