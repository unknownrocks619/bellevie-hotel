using System;
using System.Collections;
using System.Collections.Generic;
using System.Data.OleDb;
using System.Diagnostics;
using System.Globalization;
using System.IO;
using System.Net;
using System.Net.Sockets;
using System.Reflection;
using System.Security.AccessControl;
using System.Security.Cryptography;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Windows.Forms;

namespace DoorCardsReader
{
    // ---- a tiny fake hotel server on localhost (used only by --selftest) --------------------------------------

    internal class StubRequest
    {
        public string Method = "";
        public string Path = "";
        public string Auth = "";
        public string ContentType = "";
        public string Accept = "";
        public string Body = "";
    }

    internal class StubReply
    {
        public int Status = 200;
        public string Body = "{\"ok\":true}";
        public int DelayMs;
        public string Location;
    }

    internal class StubServer : IDisposable
    {
        private readonly HttpListener listener = new HttpListener();
        private readonly Thread thread;
        public readonly int Port;
        public readonly List<StubRequest> Requests = new List<StubRequest>();
        public Action<StubRequest, StubReply> Handler;

        public StubServer()
        {
            TcpListener probe = new TcpListener(IPAddress.Loopback, 0);
            probe.Start();
            Port = ((IPEndPoint)probe.LocalEndpoint).Port;
            probe.Stop();
            listener.Prefixes.Add("http://127.0.0.1:" + Port + "/");
            listener.Start();
            Handler = DefaultHandler;
            thread = new Thread(Loop);
            thread.IsBackground = true;
            thread.Start();
        }

        public string Url { get { return "http://127.0.0.1:" + Port; } }

        public static void DefaultHandler(StubRequest rq, StubReply rp)
        {
            if (rq.Path == ServerClient.PingPath)
            {
                rp.Body = "{\"ok\":true,\"name\":\"Front desk PC\",\"server_time_utc\":\"2026-12-17T14:20:05Z\",\"hotel_timezone\":\"Africa/Kinshasa\",\"interval_seconds\":60}";
            }
            else
            {
                rp.Body = "{\"ok\":true,\"received\":1,\"changed\":1}";
            }
        }

        private void Loop()
        {
            while (true)
            {
                HttpListenerContext ctx;
                try { ctx = listener.GetContext(); }
                catch (Exception) { return; }
                ThreadPool.QueueUserWorkItem(delegate { Handle(ctx); });
            }
        }

        private void Handle(HttpListenerContext ctx)
        {
            try
            {
                StubRequest rq = new StubRequest();
                rq.Method = ctx.Request.HttpMethod;
                rq.Path = ctx.Request.Url.AbsolutePath;
                rq.Auth = ctx.Request.Headers["Authorization"] ?? "";
                rq.ContentType = ctx.Request.ContentType ?? "";
                rq.Accept = ctx.Request.Headers["Accept"] ?? "";
                if (ctx.Request.HasEntityBody)
                {
                    using (StreamReader sr = new StreamReader(ctx.Request.InputStream, Encoding.UTF8)) rq.Body = sr.ReadToEnd();
                }
                StubReply rp = new StubReply();
                lock (Requests)
                {
                    Requests.Add(rq);
                    Handler(rq, rp);
                }
                if (rp.DelayMs > 0) Thread.Sleep(rp.DelayMs);
                byte[] b = Encoding.UTF8.GetBytes(rp.Body);
                ctx.Response.StatusCode = rp.Status;
                if (rp.Location != null) ctx.Response.RedirectLocation = rp.Location;
                ctx.Response.ContentType = "application/json";
                ctx.Response.ContentLength64 = b.Length;
                ctx.Response.OutputStream.Write(b, 0, b.Length);
                ctx.Response.OutputStream.Close();
            }
            catch (Exception) { }
        }

        public int Count(string method)
        {
            int n = 0;
            lock (Requests) { foreach (StubRequest r in Requests) if (r.Method == method) n++; }
            return n;
        }

        public StubRequest Last(string method)
        {
            lock (Requests)
            {
                for (int i = Requests.Count - 1; i >= 0; i--) if (Requests[i].Method == method) return Requests[i];
            }
            return null;
        }

        public void Dispose()
        {
            try { listener.Stop(); listener.Close(); } catch (Exception) { }
            try { thread.Join(2000); } catch (Exception) { }
        }
    }

    // ---- the built-in checks ----------------------------------------------------------------------------------

    internal class SkipException : Exception
    {
        public SkipException(string message) : base(message) { }
    }

    internal class TestFailure : Exception
    {
        public TestFailure(string message) : base(message) { }
    }

    internal static class SelfTest
    {
        private const string Token = "dcr_SELFTEST_TOKEN_0123456789abcdef";
        private const string CfgToken = "dcr_CONFIG_TOKEN_fedcba9876543210";
        private const string DbPw = "SelfTestPw!42";

        private static int passed, failed, skipped;
        private static string work;
        private static string dbSkipReason;
        private static string normalDb;

        private static void Check(string name, Action body)
        {
            try
            {
                body();
                passed++;
                Out.Line("PASS: " + name);
            }
            catch (SkipException ex)
            {
                skipped++;
                Out.Line("SKIP: " + name + " - " + ex.Message);
            }
            catch (Exception ex)
            {
                failed++;
                Out.Line("FAIL: " + name + " - " + (ex is TestFailure ? ex.Message : ex.GetType().Name + ": " + Log.Short(ex)));
            }
        }

        private static void Assert(bool ok, string message)
        {
            if (!ok) throw new TestFailure(message);
        }

        private static void Eq(object expected, object actual, string what)
        {
            if (!object.Equals(expected, actual))
                throw new TestFailure(what + ": expected <" + Convert.ToString(expected, CultureInfo.InvariantCulture) + "> but got <" + Convert.ToString(actual, CultureInfo.InvariantCulture) + ">");
        }

        public static int Run()
        {
            work = Path.Combine(Path.GetTempPath(), "doorcards-selftest-" + Guid.NewGuid().ToString("N").Substring(0, 8));
            Directory.CreateDirectory(work);
            ConfigStore.SetDir(Path.Combine(work, "cfg"));    // never touches C:\ProgramData
            Log.ClearSecrets();
            BtlockReader.RetryPausesMs = new int[] { 60, 60 };
            Out.Line("Door Cards Reader " + App.Version + " self test (temporary folder: " + work + ")");

            Check("guard accepts the real statements", GuardAccepts);
            Check("guard rejects 25+ bad statements", GuardRejects);
            Check("dpapi round trip, and a changed byte fails", DpapiChecks);
            Check("config: encrypted file round trip, no clear text, damage detected", ConfigChecks);
            Check("config: folder can be overridden (--config-dir, DOORCARDS_CONFIG_DIR)", ConfigDirChecks);
            Check("payload: JSON shape equals the contract", PayloadShape);
            Check("payload: heartbeat, error and part/parts shapes", PayloadOtherShapes);
            Check("dates: formatting and parsing", DateChecks);
            Check("fingerprint: stable, and changes when a card changes", FingerprintChecks);
            Check("cards are split into requests of at most 2000", SplitChecks);
            Check("server address: https required, plain http only for localhost", UrlChecks);

            bool http = true;
            try { using (StubServer probe = new StubServer()) { } }
            catch (Exception ex) { http = false; Out.Line("SKIP: all http checks - cannot start a localhost listener: " + Log.Short(ex)); skipped++; }
            if (http)
            {
                Check("http: ping answer, interval clamp, headers", HttpPing);
                Check("http: 401, 403, 422, 500 and redirects are told apart", HttpOutcomes);
                Check("http: JSON body and Authorization header arrive intact", HttpBody);
                Check("http: timeout and unreachable server are reported, not thrown", HttpTimeout);
                Check("poll: sends on change, stays quiet, heartbeat after 5 minutes", PollHeartbeat);
                Check("poll: a 500 keeps the data and is logged once", PollServerError);
                Check("poll: 401 slows the attempts to one per 5 minutes", PollAuth);
                Check("poll: database error is reported at most every 5 minutes, recovery resends", PollDbError);
                Check("poll: more than 2000 cards go in parts, fingerprint advances only when all succeed", PollParts);
                Check("poll: a 422 is not retried for the same data", PollBadPayload);
            }

            Check("db messages: plain-English hints for the usual Jet errors", DbMessages);
            Check("log: rotates at 1 MB and keeps 5 files", LogRotation);
            Check("mdb: reads doors and the cards of the window, no private columns", MdbRead);
            Check("mdb: the payload from the temporary database is correct", MdbPayload);
            Check("mdb: reading does not modify the file, and no connection stays open", MdbReadOnly);
            Check("mdb: missing columns are named in the message", MdbMissingColumn);
            Check("mdb: a database without the door-list columns is still read", MdbWithoutDoorLists);
            Check("mdb: missing file, wrong password and the Test database text", MdbErrors);
            Check("mdb: another process has the database open (shared, uncommitted change)", MdbHeldShared);
            Check("mdb: exclusive lock gives a clear error, then works after release", MdbHeldExclusive);
            if (http) Check("service class: starts, polls, and stops within 3 seconds (no install)", ServiceLoopCheck);
            if (http) Check("setup screen: Save unlocks only after both tests pass, then saves", SetupScreenCheck);

            Check("log: secrets are scrubbed if they ever reach the log", LogScrub);
            Check("log: no line contains the token or the database password", LogHasNoSecrets);

            Out.Line("");
            Out.Line(passed + " passed, " + failed + " failed, " + skipped + " skipped.");
            try { Directory.Delete(work, true); }
            catch (Exception ex) { Out.Line("(could not delete the temporary folder " + work + ": " + Log.Short(ex) + ")"); }
            if (failed == 0) Out.Line("SELFTEST RESULT: OK");
            else Out.Line("SELFTEST RESULT: FAILED");
            return failed == 0 ? 0 : 1;
        }

        // ---- guard -------------------------------------------------------------------------------------------

        private static void GuardAccepts()
        {
            string[] good = new string[]
            {
                ReadOnlyGuard.SqlCards, ReadOnlyGuard.SqlDoors, ReadOnlyGuard.SqlProbeCards, ReadOnlyGuard.SqlProbeDoors,
                ReadOnlyGuard.SqlCountCards, ReadOnlyGuard.SqlCountDoors,
                "select door_id, door_name from doors", "SELECT DOOR_ID,DOOR_NAME FROM DOORS", "  Select   *   From  IssuedCards  Where 1 = 0  ",
                "select card_no, card_type from issuedcards", "SeLeCt CoUnT(*) FrOm DoOrS"
            };
            foreach (string s in good)
            {
                try { ReadOnlyGuard.Check(s); }
                catch (ReadOnlyViolationException ex) { throw new TestFailure("should be accepted: " + s + " (" + ex.Message + ")"); }
            }
        }

        private static void GuardRejects()
        {
            string[] bad = new string[]
            {
                "INSERT INTO doors (door_id) VALUES (1)",
                "insert into doors values (1)",
                "UPDATE doors SET door_name = 1",
                "update issuedcards set card_status = 0",
                "DELETE FROM doors",
                "DeLeTe FROM issuedcards",
                "DROP TABLE doors",
                "dRoP TaBlE issuedcards",
                "ALTER TABLE doors ADD COLUMN x TEXT",
                "CREATE TABLE x (a LONG)",
                "EXEC xp_cmdshell",
                "EXECUTE sp_help",
                "SELECT * FROM sysinfo",
                "SELECT * FROM sysinfo WHERE 1=0",
                "select * from operators",
                "SELECT * FROM blacklists WHERE 1=0",
                "SELECT door_id FROM doors; DELETE FROM doors",
                "SELECT door_id FROM doors;",
                "SELECT door_id FROM doors WHERE door_id IN (SELECT card_id FROM guestinfo)",
                "SELECT (SELECT TOP 1 card_id FROM issuedcards) FROM doors",
                "SELECT door_id FROM doors -- comment",
                "SELECT door_id FROM doors /* comment */",
                "SELECT door_id /* x */ FROM doors",
                "SELECT door_id FROM doors WHERE 1=1",
                "SELECT * FROM doors",
                "SELECT * FROM issuedcards",
                "SELECT door_id FROM doors WHERE 1=0",
                "SELECT holder_name FROM issuedcards",
                "SELECT card_no, holder_id FROM issuedcards",
                "SELECT card_id FROM issuedcards",
                "SELECT card_no INTO newtable FROM issuedcards",
                "SELECT door_id FROM doors UNION SELECT card_id FROM issuedcards",
                "SELECT door_id FROM doors, sysinfo",
                "SELECT door_id FROM doors INNER JOIN operators ON 1=1",
                "SELECT door_id FROM [sysinfo]",
                "SELECT door_id FROM doors WHERE door_name = 'x'",
                "SELECT door_id FROM doors\r\n; DROP TABLE doors",
                "  \r\n DROP TABLE doors",
                "SELECT",
                "SELECT FROM doors",
                "FROM doors SELECT door_id",
                "",
                "   ",
                null
            };
            int tested = 0;
            foreach (string s in bad)
            {
                tested++;
                try
                {
                    ReadOnlyGuard.Check(s);
                    throw new TestFailure("was accepted but must be refused: " + (s ?? "(null)"));
                }
                catch (ReadOnlyViolationException) { }
            }
            Assert(tested >= 25, "too few bad statements tested");
        }

        // ---- DPAPI and config ----------------------------------------------------------------------------------

        private static void DpapiChecks()
        {
            byte[] plain = Encoding.UTF8.GetBytes("a secret sentence 12345");
            byte[] blob = ConfigStore.Protect(plain);
            Assert(Encoding.UTF8.GetString(blob).IndexOf("secret sentence", StringComparison.Ordinal) < 0, "blob contains the clear text");
            byte[] back = ConfigStore.Unprotect(blob);
            Eq(Convert.ToBase64String(plain), Convert.ToBase64String(back), "round trip");

            int[] positions = new int[] { 0, 1, blob.Length / 2, blob.Length - 1 };
            foreach (int pos in positions)
            {
                byte[] bad = (byte[])blob.Clone();
                bad[pos] ^= 0x01;
                bool failedAsExpected = false;
                try { ConfigStore.Unprotect(bad); }
                catch (CryptographicException) { failedAsExpected = true; }
                Assert(failedAsExpected, "a changed byte at position " + pos + " was NOT detected");
            }

            bool wrongEntropyFails = false;
            try { ProtectedData.Unprotect(blob, Encoding.ASCII.GetBytes("another application"), DataProtectionScope.LocalMachine); }
            catch (CryptographicException) { wrongEntropyFails = true; }
            Assert(wrongEntropyFails, "decrypting with other entropy worked");
        }

        private static void ConfigChecks()
        {
            AppConfig c = new AppConfig();
            c.ServerUrl = "https://hotel.example.com";
            c.Token = CfgToken;
            c.DbPath = Path.Combine(work, "some.mdb");
            c.DbPassword = DbPw;
            ConfigStore.Save(c);
            Assert(ConfigStore.Exists(), "config.dat was not created");
            Assert(ConfigStore.FilePath.StartsWith(work, StringComparison.OrdinalIgnoreCase), "config.dat is outside the test folder: " + ConfigStore.FilePath);

            byte[] file = File.ReadAllBytes(ConfigStore.FilePath);
            string asAscii = Encoding.ASCII.GetString(file);
            string asUtf16 = Encoding.Unicode.GetString(file);
            Assert(asAscii.IndexOf(CfgToken, StringComparison.Ordinal) < 0 && asUtf16.IndexOf(CfgToken, StringComparison.Ordinal) < 0, "the token is visible in config.dat");
            Assert(asAscii.IndexOf(DbPw, StringComparison.Ordinal) < 0 && asUtf16.IndexOf(DbPw, StringComparison.Ordinal) < 0, "the database password is visible in config.dat");
            Assert(asAscii.IndexOf("hotel.example.com", StringComparison.Ordinal) < 0, "the server address is visible in config.dat");

            AppConfig back = ConfigStore.Load();
            Eq(c.ServerUrl, back.ServerUrl, "server url");
            Eq(c.Token, back.Token, "token");
            Eq(c.DbPath, back.DbPath, "db path");
            Eq(c.DbPassword, back.DbPassword, "db password");

            byte[] damaged = (byte[])file.Clone();
            damaged[damaged.Length / 2] ^= 0x10;
            File.WriteAllBytes(ConfigStore.FilePath, damaged);
            bool detected = false;
            try { ConfigStore.Load(); }
            catch (ConfigException) { detected = true; }
            Assert(detected, "a damaged config.dat was accepted");

            string acl = Path.Combine(work, "acl-test.bin");
            File.WriteAllBytes(acl, new byte[] { 1, 2, 3 });
            ConfigStore.Harden(acl, true);
            Eq(3, File.ReadAllBytes(acl).Length, "file readable after hardening");
            FileSecurity sec = File.GetAccessControl(acl);
            int rules = sec.GetAccessRules(true, true, typeof(System.Security.Principal.SecurityIdentifier)).Count;
            Assert(rules == 3, "expected 3 access rules (SYSTEM, Administrators, current user), found " + rules);
            Assert(sec.AreAccessRulesProtected, "the file still inherits permissions from its folder");
            Log.ClearSecrets();   // so that the later "no secret in the log" check is a real check
        }

        private static void ConfigDirChecks()
        {
            string saveEnv = Environment.GetEnvironmentVariable("DOORCARDS_CONFIG_DIR");
            string keep = ConfigStore.Dir;
            try
            {
                string expectedDefault = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.CommonApplicationData), "DoorCardsReader");
                Eq(expectedDefault, ConfigStore.DefaultDir, "default folder");

                ConfigStore.SetDir(null);
                Environment.SetEnvironmentVariable("DOORCARDS_CONFIG_DIR", Path.Combine(work, "from-env"));
                Eq(Path.Combine(work, "from-env"), ConfigStore.Dir, "folder from the environment variable");
                Assert(!ConfigStore.IsDefaultDir, "env folder is reported as default");

                ConfigStore.SetDir(Path.Combine(work, "from-arg"));
                Eq(Path.Combine(work, "from-arg"), ConfigStore.Dir, "--config-dir wins over the environment variable");
            }
            finally
            {
                Environment.SetEnvironmentVariable("DOORCARDS_CONFIG_DIR", saveEnv);
                ConfigStore.SetDir(keep);
            }
        }

        // ---- payload -----------------------------------------------------------------------------------------

        private static List<object> Arr(object o)
        {
            List<object> l = new List<object>();
            IEnumerable e = o as IEnumerable;
            if (e == null || o is string) throw new TestFailure("not a JSON array");
            foreach (object x in e) l.Add(x);
            return l;
        }

        private static Dictionary<string, object> Obj(object o)
        {
            Dictionary<string, object> d = o as Dictionary<string, object>;
            if (d == null) throw new TestFailure("not a JSON object");
            return d;
        }

        private static void KeysAre(Dictionary<string, object> d, string[] keys, string what)
        {
            List<string> have = new List<string>(d.Keys);
            have.Sort(StringComparer.Ordinal);
            List<string> want = new List<string>(keys);
            want.Sort(StringComparer.Ordinal);
            Eq(string.Join(",", want.ToArray()), string.Join(",", have.ToArray()), what + " keys");
        }

        private static BtlockData Data(int cards)
        {
            BtlockData d = new BtlockData();
            d.Doors.Add(new Door { Id = "004002", Name = "4002" });
            d.Doors.Add(new Door { Id = "004003", Name = "4003" });
            for (int i = 0; i < cards; i++)
            {
                Card c = new Card();
                c.No = 850000000 + i;
                c.Type = "G";
                c.DoorId = (i % 2 == 0) ? "004002" : "004003";
                c.Begin = new DateTime(2026, 12, 16, 10, 3, 0);
                c.End = new DateTime(2026, 12, 26, 12, 30, 0);
                c.Status = 0;
                c.IssuerId = "rec";
                c.Issued = new DateTime(2026, 12, 16, 10, 33, 32);
                c.Computer = "FRONTDESK";
                d.Cards.Add(c);
            }
            d.RowsRead = cards;
            return d;
        }

        private static void PayloadShape()
        {
            BtlockData d = Data(2);
            d.Cards[1].Begin = null;
            d.Cards[1].End = null;
            d.Cards[1].Status = null;
            d.Cards[1].IssuerId = "Ren\u00e9 \"quoted\" \\ back";
            d.Cards[1].DisablerId = "rec";
            d.Cards[1].Disabled = new DateTime(2026, 12, 17, 8, 15, 0);
            d.Doors[1].Name = "Caf\u00e9 bar";
            string json = Payload.Snapshot(new DateTime(2026, 12, 17, 14, 20, 5, DateTimeKind.Utc), d.Doors, d.Cards, 1, 1);

            foreach (char ch in json) Assert(ch < 128, "the payload contains a non-ASCII character");
            Assert(json.IndexOf("\\u00e9", StringComparison.Ordinal) > 0, "accents are not escaped as \\u00e9");

            Dictionary<string, object> root = Obj(Json.Parse(json));
            KeysAre(root, new string[] { "agent_version", "computer", "sent_at_utc", "state", "heartbeat", "error", "engine", "window_days", "doors", "cards" }, "top level");
            Eq("1.0.0", root["agent_version"], "agent_version");
            Eq(Environment.MachineName, root["computer"], "computer");
            Eq("2026-12-17T14:20:05Z", root["sent_at_utc"], "sent_at_utc");
            Eq("ok", root["state"], "state");
            Eq(false, root["heartbeat"], "heartbeat");
            Assert(root["error"] == null, "error must be null");
            Eq("access", root["engine"], "engine");
            Eq(60, root["window_days"], "window_days");

            List<object> doors = Arr(root["doors"]);
            Eq(2, doors.Count, "door count");
            KeysAre(Obj(doors[0]), new string[] { "door_id", "door_name" }, "door");
            Eq("Caf\u00e9 bar", Obj(doors[1])["door_name"], "accent survives the round trip");

            List<object> cards = Arr(root["cards"]);
            Eq(2, cards.Count, "card count");
            string[] cardKeys = new string[] { "card_no", "card_type", "door_id", "begin_time", "end_time", "card_status", "issuer_id", "issued_time", "disabler_id", "disabled_time", "computer_name", "inner_doors", "common_doors" };
            Regex time = new Regex(@"^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d$");
            foreach (object o in cards)
            {
                Dictionary<string, object> c = Obj(o);
                KeysAre(c, cardKeys, "card");
                Assert(c["card_no"] is int, "card_no must be a JSON number");
                foreach (string k in new string[] { "begin_time", "end_time", "issued_time", "disabled_time" })
                    Assert(c[k] == null || time.IsMatch((string)c[k]), k + " has the wrong format (no time zone allowed)");
            }
            Dictionary<string, object> c0 = Obj(cards[0]);
            Eq(850000000, c0["card_no"], "card_no");
            Eq("G", c0["card_type"], "card_type");
            Eq("2026-12-26T12:30:00", c0["end_time"], "end_time");
            Eq(0, c0["card_status"], "card_status");
            Assert(c0["disabler_id"] == null && c0["disabled_time"] == null, "missing values must be null");
            Dictionary<string, object> c1 = Obj(cards[1]);
            Assert(c1["begin_time"] == null && c1["end_time"] == null && c1["card_status"] == null, "NULL columns must give JSON null");
            Eq("Ren\u00e9 \"quoted\" \\ back", c1["issuer_id"], "escaping");
            Eq("2026-12-17T08:15:00", c1["disabled_time"], "disabled_time");

            // the exact card text of the contract example
            Card ex = new Card();
            ex.No = 850732408; ex.Type = "G"; ex.DoorId = "004002";
            ex.Begin = new DateTime(2026, 12, 16, 10, 3, 0); ex.End = new DateTime(2026, 12, 26, 12, 30, 0);
            ex.Status = 0; ex.IssuerId = "rec"; ex.Issued = new DateTime(2026, 12, 16, 10, 33, 32); ex.Computer = "FRONTDESK";
            StringBuilder sb = new StringBuilder();
            Payload.AppendCards(sb, new List<Card> { ex });
            Eq("[{\"card_no\":850732408,\"card_type\":\"G\",\"door_id\":\"004002\",\"begin_time\":\"2026-12-16T10:03:00\",\"end_time\":\"2026-12-26T12:30:00\",\"card_status\":0,\"issuer_id\":\"rec\",\"issued_time\":\"2026-12-16T10:33:32\",\"disabler_id\":null,\"disabled_time\":null,\"computer_name\":\"FRONTDESK\",\"inner_doors\":null,\"common_doors\":null}]",
                sb.ToString(), "contract example card");

            // the pretty printer must not change the content
            string pretty = Json.Pretty(json);
            Assert(pretty.Contains("\r\n"), "pretty printer did nothing");
            Eq(new JsonCanon().Canon(json), new JsonCanon().Canon(pretty), "pretty printing changed the content");
        }

        /// <summary>Re-serialises parsed JSON so two texts can be compared by content.</summary>
        private class JsonCanon
        {
            public string Canon(string json)
            {
                StringBuilder sb = new StringBuilder();
                Walk(Json.Parse(json), sb);
                return sb.ToString();
            }

            private void Walk(object o, StringBuilder sb)
            {
                Dictionary<string, object> d = o as Dictionary<string, object>;
                if (d != null)
                {
                    List<string> keys = new List<string>(d.Keys);
                    keys.Sort(StringComparer.Ordinal);
                    sb.Append('{');
                    foreach (string k in keys) { sb.Append(k).Append('='); Walk(d[k], sb); sb.Append(';'); }
                    sb.Append('}');
                    return;
                }
                if (o is IEnumerable && !(o is string))
                {
                    sb.Append('[');
                    foreach (object x in (IEnumerable)o) { Walk(x, sb); sb.Append(','); }
                    sb.Append(']');
                    return;
                }
                sb.Append(o == null ? "null" : o.GetType().Name + ":" + Convert.ToString(o, CultureInfo.InvariantCulture));
            }
        }

        private static void PayloadOtherShapes()
        {
            DateTime t = new DateTime(2026, 12, 17, 14, 20, 5, DateTimeKind.Utc);
            Dictionary<string, object> hb = Obj(Json.Parse(Payload.Heartbeat(t)));
            KeysAre(hb, new string[] { "agent_version", "computer", "sent_at_utc", "state", "heartbeat", "error", "engine", "window_days" }, "heartbeat");
            Eq(true, hb["heartbeat"], "heartbeat flag");
            Eq("ok", hb["state"], "heartbeat state");

            Dictionary<string, object> er = Obj(Json.Parse(Payload.ErrorReport(t, "The database is locked by another program.\r\nsecond line")));
            KeysAre(er, new string[] { "agent_version", "computer", "sent_at_utc", "state", "heartbeat", "error", "engine", "window_days" }, "error report");
            Eq("error", er["state"], "error state");
            Eq(false, er["heartbeat"], "error heartbeat flag");
            Eq("The database is locked by another program. second line", er["error"], "error text");

            BtlockData d = Data(3);
            Dictionary<string, object> one = Obj(Json.Parse(Payload.Snapshot(t, d.Doors, d.Cards, 1, 1)));
            Assert(!one.ContainsKey("part") && !one.ContainsKey("parts"), "part/parts must be absent for a single request");
            Dictionary<string, object> many = Obj(Json.Parse(Payload.Snapshot(t, d.Doors, d.Cards, 2, 3)));
            Eq(2, many["part"], "part");
            Eq(3, many["parts"], "parts");
        }

        private static void DateChecks()
        {
            CultureInfo keep = Thread.CurrentThread.CurrentCulture;
            try
            {
                // a culture with another calendar and date order must not change anything
                Thread.CurrentThread.CurrentCulture = new CultureInfo("th-TH");
                Eq(null, Dates.Format(null), "null date");
                Eq("2026-12-17T08:05:09", Dates.Format(new DateTime(2026, 12, 17, 8, 5, 9)), "format");
                Eq("2026-12-17T14:20:05Z", Dates.FormatUtc(new DateTime(2026, 12, 17, 14, 20, 5)), "format utc");

                int bad = 0;
                Eq(new DateTime(2026, 12, 17, 8, 5, 9), Dates.Parse("2026-12-17 08:05:09", ref bad), "yyyy-MM-dd HH:mm:ss");
                Eq(new DateTime(2026, 12, 17, 8, 5, 9), Dates.Parse("17/12/2026 08:05:09", ref bad), "dd/MM/yyyy HH:mm:ss");
                Eq(new DateTime(2026, 12, 17, 8, 5, 0), Dates.Parse("17/12/2026 08:05", ref bad), "dd/MM/yyyy HH:mm");
                Eq(new DateTime(2026, 12, 17), Dates.Parse("2026-12-17", ref bad), "yyyy-MM-dd");
                Eq(new DateTime(2026, 1, 2, 3, 4, 5), Dates.Parse("02/01/2026 03:04:05", ref bad), "day first, not month first");
                Eq(new DateTime(2026, 12, 17, 8, 5, 9), Dates.Parse(new DateTime(2026, 12, 17, 8, 5, 9), ref bad), "DateTime passes through");
                Assert(Dates.Parse(DBNull.Value, ref bad) == null, "DBNull");
                Assert(Dates.Parse(null, ref bad) == null, "null");
                Assert(Dates.Parse("   ", ref bad) == null, "blank");
                Eq(0, bad, "good values must not count as bad");
                Assert(Dates.Parse("not a date", ref bad) == null, "garbage gives null");
                Assert(Dates.Parse("31/31/2026", ref bad) == null, "impossible date gives null");
                Eq(2, bad, "bad values are counted");
            }
            finally
            {
                Thread.CurrentThread.CurrentCulture = keep;
            }
        }

        private static void FingerprintChecks()
        {
            BtlockData a = Data(5);
            string f1 = Payload.Fingerprint(a.Doors, a.Cards);
            Assert(Regex.IsMatch(f1, "^[0-9a-f]{40}$"), "fingerprint is not 40 hex characters");
            Eq(f1, Payload.Fingerprint(Data(5).Doors, Data(5).Cards), "same data");

            BtlockData rev = Data(5);
            rev.Cards.Reverse();
            rev.Doors.Reverse();
            Eq(f1, Payload.Fingerprint(rev.Doors, rev.Cards), "row order must not matter");

            BtlockData c1 = Data(5); c1.Cards[2].End = c1.Cards[2].End.Value.AddMinutes(1);
            Assert(f1 != Payload.Fingerprint(c1.Doors, c1.Cards), "end time change not noticed");
            BtlockData c2 = Data(5); c2.Cards[0].DisablerId = "rec";
            Assert(f1 != Payload.Fingerprint(c2.Doors, c2.Cards), "disabler change not noticed");
            BtlockData c3 = Data(5); c3.Cards[4].Status = 3;
            Assert(f1 != Payload.Fingerprint(c3.Doors, c3.Cards), "status change not noticed");
            BtlockData c4 = Data(6);
            Assert(f1 != Payload.Fingerprint(c4.Doors, c4.Cards), "new card not noticed");
            BtlockData c5 = Data(5); c5.Doors[0].Name = "4002A";
            Assert(f1 != Payload.Fingerprint(c5.Doors, c5.Cards), "door change not noticed");
        }

        private static void SplitChecks()
        {
            List<List<Card>> p = Payload.Split(Data(4500).Cards);
            Eq(3, p.Count, "4500 cards");
            Eq(2000, p[0].Count, "part 1");
            Eq(2000, p[1].Count, "part 2");
            Eq(500, p[2].Count, "part 3");
            Eq(1, Payload.Split(Data(2000).Cards).Count, "2000 cards");
            Eq(2, Payload.Split(Data(2001).Cards).Count, "2001 cards");
            Eq(1, Payload.Split(Data(0).Cards).Count, "no cards still makes one request");
        }

        private static void UrlChecks()
        {
            string err;
            Eq("https://hotel.example.com", ServerClient.NormalizeBase("https://hotel.example.com/", out err), "https ok");
            Eq("https://hotel.example.com/app", ServerClient.NormalizeBase("  https://hotel.example.com/app/ ", out err), "https with path");
            Eq("http://127.0.0.1:8080", ServerClient.NormalizeBase("http://127.0.0.1:8080", out err), "127.0.0.1 over http allowed");
            Eq("http://localhost:8000", ServerClient.NormalizeBase("http://localhost:8000/", out err), "localhost over http allowed");
            Assert(ServerClient.NormalizeBase("http://[::1]:8000", out err) != null, "::1 over http allowed");
            string[] refused = new string[]
            {
                "http://hotel.example.com", "http://example.com:443", "http://localhost.evil.com", "http://127.0.0.1.evil.com",
                "http://10.0.0.5", "ftp://hotel.example.com", "hotel.example.com", "", "   ", "https://user:pw@hotel.example.com",
                "https://hotel.example.com/?x=1", "javascript:alert(1)", "file:///C:/x"
            };
            foreach (string r in refused)
            {
                string e;
                Assert(ServerClient.NormalizeBase(r, out e) == null && !string.IsNullOrEmpty(e), "must be refused: '" + r + "'");
            }
            // and the client really refuses to send to it
            HttpResult res = ServerClient.Get("http://hotel.example.com", Token, ServerClient.PingPath);
            Assert(!res.Ok && res.Status == 0 && res.Message.Contains("https"), "a plain http request to a remote host must not be sent");
        }

        // ---- http against the localhost stub ---------------------------------------------------------------------

        private static void HttpPing()
        {
            using (StubServer s = new StubServer())
            {
                PingResult p = ServerClient.Ping(s.Url, Token);
                Assert(p.Ok, "ping failed: " + p.Message);
                Eq("Front desk PC", p.Name, "name");
                Eq("Africa/Kinshasa", p.HotelTimezone, "time zone");
                Eq("2026-12-17T14:20:05Z", p.ServerTimeUtc, "server time");
                Eq(60, p.IntervalSeconds, "interval");
                Assert(p.Message.Contains("Front desk PC") && p.Message.Contains("Africa/Kinshasa") && p.Message.Contains("60"), "message misses name, zone or interval: " + p.Message);

                StubRequest r = s.Last("GET");
                Eq(ServerClient.PingPath, r.Path, "ping path");
                Eq("Bearer " + Token, r.Auth, "Authorization header");
                Assert(r.Accept.Contains("application/json"), "Accept header");

                int[] sent = new int[] { 5, 29, 30, 120, 300, 301, 99999 };
                int[] want = new int[] { 30, 30, 30, 120, 300, 300, 300 };
                for (int i = 0; i < sent.Length; i++)
                {
                    int iv = sent[i];
                    s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Body = "{\"ok\":true,\"name\":\"X\",\"interval_seconds\":" + iv + "}"; };
                    Eq(want[i], ServerClient.Ping(s.Url, Token).IntervalSeconds, "interval " + iv + " clamped");
                }
                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Body = "{\"ok\":true,\"name\":\"X\"}"; };
                Eq(60, ServerClient.Ping(s.Url, Token).IntervalSeconds, "default interval when the server says nothing");
                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Body = "<html>not json</html>"; };
                Assert(!ServerClient.Ping(s.Url, Token).Ok, "a non-JSON answer must not count as OK");
            }
        }

        private static void HttpOutcomes()
        {
            using (StubServer s = new StubServer())
            {
                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Status = 401; rp.Body = "{\"ok\":false,\"error\":\"bad_token\"}"; };
                PingResult p = ServerClient.Ping(s.Url, Token);
                Assert(!p.Ok && p.Outcome == Outcome.BadToken && p.Message.Length > 20, "401 for ping");
                Assert(!p.Message.Contains(Token), "the token is in a message");

                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Status = 403; rp.Body = "{\"ok\":false,\"error\":\"switched_off\"}"; };
                p = ServerClient.Ping(s.Url, Token);
                Assert(!p.Ok && p.Outcome == Outcome.SwitchedOff && p.Message.Contains("switched off"), "403 for ping");

                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Status = 409; rp.Body = "{\"ok\":false,\"error\":\"not_started\"}"; };
                HttpResult r409 = ServerClient.Post(s.Url, Token, ServerClient.SnapshotPath, "{}");
                Assert(r409.Outcome == Outcome.NotStarted && r409.Message.Contains("Start integration"), "409 is told apart: " + r409.Message);

                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Body = "{\"ok\":true,\"name\":\"X\",\"started\":false}"; };
                p = ServerClient.Ping(s.Url, Token);
                Assert(p.Ok && !p.Started && p.Message.Contains("Start integration"), "ping says the integration is not started");
                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Body = "{\"ok\":true,\"name\":\"X\",\"started\":true}"; };
                Assert(ServerClient.Ping(s.Url, Token).Started, "ping says started");

                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Status = 422; rp.Body = "{\"ok\":false,\"error\":\"bad_payload\",\"message\":\"cards.0.card_no is required\"}"; };
                HttpResult r = ServerClient.Post(s.Url, Token, ServerClient.SnapshotPath, "{}");
                Assert(r.Outcome == Outcome.BadPayload && r.Message.Contains("cards.0.card_no"), "422: " + r.Message);

                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Status = 500; rp.Body = "oops"; };
                r = ServerClient.Post(s.Url, Token, ServerClient.SnapshotPath, "{}");
                Assert(r.Outcome == Outcome.ServerError && r.Status == 500, "500");

                int hits = 0;
                s.Handler = delegate(StubRequest rq, StubReply rp)
                {
                    hits++;
                    rp.Status = 302;
                    rp.Location = s.Url + "/elsewhere";
                };
                r = ServerClient.Post(s.Url, Token, ServerClient.SnapshotPath, "{}");
                Assert(r.Outcome == Outcome.ServerError && r.Status == 302, "a redirect must be reported, not followed");
                Eq(1, hits, "the redirect target must not be requested (the token would travel with it)");
            }
        }

        private static void HttpBody()
        {
            using (StubServer s = new StubServer())
            {
                BtlockData d = Data(3);
                d.Doors[0].Name = "Caf\u00e9";
                string json = Payload.Snapshot(DateTime.UtcNow, d.Doors, d.Cards, 1, 1);
                HttpResult r = ServerClient.Post(s.Url, Token, ServerClient.SnapshotPath, json);
                Assert(r.Ok, "post failed: " + r.Message);
                StubRequest q = s.Last("POST");
                Eq(ServerClient.SnapshotPath, q.Path, "path");
                Eq("Bearer " + Token, q.Auth, "Authorization header");
                Assert(q.ContentType.StartsWith("application/json"), "Content-Type was " + q.ContentType);
                Eq(json, q.Body, "the body must arrive byte for byte");
                Eq(json.Length, r.BytesSent, "bytes sent");
            }
        }

        private static void HttpTimeout()
        {
            int keep = ServerClient.TimeoutMs;
            try
            {
                using (StubServer s = new StubServer())
                {
                    s.Handler = delegate(StubRequest rq, StubReply rp) { rp.DelayMs = 3000; };
                    ServerClient.TimeoutMs = 700;
                    Stopwatch sw = Stopwatch.StartNew();
                    HttpResult r = ServerClient.Post(s.Url, Token, ServerClient.SnapshotPath, "{}");
                    sw.Stop();
                    Assert(r.Outcome == Outcome.Unreachable, "a timeout must be reported as Unreachable, was " + r.Outcome);
                    Assert(r.Message.Contains("did not answer"), "message: " + r.Message);
                    Assert(sw.ElapsedMilliseconds < 2500, "the timeout took " + sw.ElapsedMilliseconds + " ms");
                }
                // nobody listens on this port
                TcpListener tl = new TcpListener(IPAddress.Loopback, 0);
                tl.Start();
                int dead = ((IPEndPoint)tl.LocalEndpoint).Port;
                tl.Stop();
                ServerClient.TimeoutMs = 3000;
                HttpResult u = ServerClient.Get("http://127.0.0.1:" + dead, Token, ServerClient.PingPath);
                Assert(u.Outcome == Outcome.Unreachable && u.Message.Length > 10, "unreachable: " + u.Outcome + " " + u.Message);
            }
            finally
            {
                ServerClient.TimeoutMs = keep;
            }
        }

        // ---- the poll loop with a fake reader ----------------------------------------------------------------------

        private static PollLoop Loop(StubServer s, Func<DateTime, BtlockData> reader, DateTime[] clock)
        {
            AppConfig cfg = new AppConfig();
            cfg.ServerUrl = s.Url;
            cfg.Token = Token;
            cfg.DbPath = "unused.mdb";
            PollLoop l = new PollLoop(cfg, null);
            l.Reader = reader;
            l.UtcNow = delegate { return clock[0]; };
            return l;
        }

        private static DateTime T0 { get { return new DateTime(2026, 12, 17, 14, 0, 0, DateTimeKind.Utc); } }

        private static int LogCount(string text)
        {
            int n = 0;
            try
            {
                if (!File.Exists(Log.CurrentFile)) return 0;
                string all = File.ReadAllText(Log.CurrentFile);
                int i = 0;
                while ((i = all.IndexOf(text, i, StringComparison.Ordinal)) >= 0) { n++; i += text.Length; }
            }
            catch (Exception) { }
            return n;
        }

        private static void PollHeartbeat()
        {
            using (StubServer s = new StubServer())
            {
                BtlockData data = Data(4);
                DateTime[] clock = new DateTime[] { T0 };
                PollLoop l = Loop(s, delegate(DateTime n) { return data; }, clock);

                CycleResult r = l.RunCycle(false);
                Assert(r.Sent && r.ExitCode == 0, "cycle 1 should send: " + r.Outcome);
                Eq(1, s.Count("GET"), "one ping at the start");
                Eq(1, s.Count("POST"), "one snapshot");
                Dictionary<string, object> b = Obj(Json.Parse(s.Last("POST").Body));
                Eq(false, b["heartbeat"], "first post is data");
                Eq(4, Arr(b["cards"]).Count, "cards in the first post");

                clock[0] = T0.AddSeconds(60);
                r = l.RunCycle(false);
                Assert(r.Skipped, "cycle 2 should do nothing: " + r.Outcome);
                Eq(1, s.Count("POST"), "no post when nothing changed");

                clock[0] = T0.AddSeconds(4 * 60 + 59);
                l.RunCycle(false);
                Eq(1, s.Count("POST"), "no heartbeat before 5 minutes");

                clock[0] = T0.AddMinutes(6);
                r = l.RunCycle(false);
                Assert(r.Sent, "cycle 4 should send a heartbeat");
                Eq(2, s.Count("POST"), "heartbeat post");
                b = Obj(Json.Parse(s.Last("POST").Body));
                Eq(true, b["heartbeat"], "heartbeat flag");
                Assert(!b.ContainsKey("cards") && !b.ContainsKey("doors"), "a heartbeat carries no doors or cards");

                data = Data(5);
                clock[0] = T0.AddMinutes(7);
                r = l.RunCycle(false);
                Assert(r.Sent, "changed data must be sent");
                Eq(3, s.Count("POST"), "data post after the change");
                b = Obj(Json.Parse(s.Last("POST").Body));
                Eq(false, b["heartbeat"], "data, not heartbeat");
                Eq(5, Arr(b["cards"]).Count, "cards after the change");
                Eq(1, s.Count("GET"), "no second ping within 30 minutes");

                clock[0] = T0.AddMinutes(31);
                l.RunCycle(false);
                Eq(2, s.Count("GET"), "ping again after 30 minutes");
            }
        }

        private static void PollServerError()
        {
            using (StubServer s = new StubServer())
            {
                int posts = 0;
                s.Handler = delegate(StubRequest rq, StubReply rp)
                {
                    if (rq.Method == "POST" && ++posts <= 2) { rp.Status = 500; rp.Body = "{\"ok\":false}"; return; }
                    StubServer.DefaultHandler(rq, rp);
                };
                BtlockData data = Data(3);
                DateTime[] clock = new DateTime[] { T0 };
                PollLoop l = Loop(s, delegate(DateTime n) { return data; }, clock);
                int logged0 = LogCount("Cannot deliver to the server");
                int again0 = LogCount("The server is reachable again");

                CycleResult r = l.RunCycle(false);
                Eq(2, r.ExitCode, "exit code on a 500");
                Assert(!r.Sent, "nothing was delivered");
                clock[0] = T0.AddSeconds(60);
                r = l.RunCycle(false);
                Eq(2, r.ExitCode, "still failing");
                clock[0] = T0.AddSeconds(120);
                r = l.RunCycle(false);
                Eq(0, r.ExitCode, "third cycle succeeds");
                Assert(r.Sent, "the kept data is sent");
                Eq(3, s.Count("POST"), "the data was posted again each cycle until accepted");
                Eq(3, Arr(Obj(Json.Parse(s.Last("POST").Body))["cards"]).Count, "the same cards");
                Eq(1, LogCount("Cannot deliver to the server") - logged0, "the failure is logged once, not every cycle");
                Eq(1, LogCount("The server is reachable again") - again0, "recovery is logged once");
            }
        }

        private static void PollAuth()
        {
            // 1: ping refused
            using (StubServer s = new StubServer())
            {
                s.Handler = delegate(StubRequest rq, StubReply rp) { rp.Status = 401; rp.Body = "{\"ok\":false,\"error\":\"bad_token\"}"; };
                DateTime[] clock = new DateTime[] { T0 };
                BtlockData data = Data(2);
                PollLoop l = Loop(s, delegate(DateTime n) { return data; }, clock);
                int logged0 = LogCount("Server check failed");
                l.RunCycle(false);
                Eq(1, s.Requests.Count, "first cycle: one ping");
                Assert(l.WaitSeconds() >= 300, "the loop must slow down to 5 minutes, waits " + l.WaitSeconds());
                clock[0] = T0.AddSeconds(60);
                l.RunCycle(false);
                clock[0] = T0.AddMinutes(4);
                l.RunCycle(false);
                Eq(1, s.Requests.Count, "no request within 5 minutes");
                clock[0] = T0.AddSeconds(5 * 60 + 5);
                l.RunCycle(false);
                Eq(2, s.Requests.Count, "one more attempt after 5 minutes");
                Eq(0, s.Count("POST"), "no data is posted while the token is refused");
                Eq(1, LogCount("Server check failed") - logged0, "logged once, not every attempt");
            }
            // 2: ping fine, snapshot refused
            using (StubServer s = new StubServer())
            {
                s.Handler = delegate(StubRequest rq, StubReply rp)
                {
                    if (rq.Method == "POST") { rp.Status = 403; rp.Body = "{\"ok\":false,\"error\":\"switched_off\"}"; }
                    else StubServer.DefaultHandler(rq, rp);
                };
                DateTime[] clock = new DateTime[] { T0 };
                BtlockData data = Data(2);
                PollLoop l = Loop(s, delegate(DateTime n) { return data; }, clock);
                CycleResult r = l.RunCycle(false);
                Eq(2, r.ExitCode, "exit code");
                Eq(1, s.Count("POST"), "one post");
                Assert(l.WaitSeconds() >= 300, "slow down after 403");
                clock[0] = T0.AddSeconds(60);
                l.RunCycle(false);
                Eq(1, s.Count("POST"), "no post within 5 minutes");
                clock[0] = T0.AddSeconds(5 * 60 + 5);
                l.RunCycle(false);
                Eq(2, s.Count("POST"), "tries again after 5 minutes");
            }
        }

        private static void PollDbError()
        {
            using (StubServer s = new StubServer())
            {
                bool broken = true;
                BtlockData data = Data(3);
                DateTime[] clock = new DateTime[] { T0 };
                PollLoop l = Loop(s, delegate(DateTime n)
                {
                    if (broken) throw new DatabaseException("The database is locked by another program (BTLock may have it open exclusively).");
                    return data;
                }, clock);

                CycleResult r = l.RunCycle(false);
                Eq(1, r.ExitCode, "exit code on a database problem");
                Eq(1, s.Count("POST"), "an error report is sent");
                Dictionary<string, object> b = Obj(Json.Parse(s.Last("POST").Body));
                Eq("error", b["state"], "state");
                Assert(((string)b["error"]).Contains("locked"), "error text: " + b["error"]);
                Assert(!b.ContainsKey("cards"), "no cards in an error report");

                clock[0] = T0.AddSeconds(60);
                l.RunCycle(false);
                clock[0] = T0.AddMinutes(4);
                l.RunCycle(false);
                Eq(1, s.Count("POST"), "error reports at most once per 5 minutes");
                clock[0] = T0.AddMinutes(6);
                l.RunCycle(false);
                Eq(2, s.Count("POST"), "error report repeated after 5 minutes");

                broken = false;
                clock[0] = T0.AddMinutes(7);
                r = l.RunCycle(false);
                Eq(0, r.ExitCode, "recovered");
                Eq(3, s.Count("POST"), "data is sent right after recovery");
                b = Obj(Json.Parse(s.Last("POST").Body));
                Eq("ok", b["state"], "state after recovery");
                Eq(3, Arr(b["cards"]).Count, "the full data, not a heartbeat");
            }
        }

        private static void PollParts()
        {
            using (StubServer s = new StubServer())
            {
                BtlockData data = Data(4500);
                DateTime[] clock = new DateTime[] { T0 };
                PollLoop l = Loop(s, delegate(DateTime n) { return data; }, clock);
                CycleResult r = l.RunCycle(false);
                Assert(r.Sent, "sent");
                Eq(3, s.Count("POST"), "three requests");
                List<StubRequest> posts = new List<StubRequest>();
                foreach (StubRequest q in s.Requests) if (q.Method == "POST") posts.Add(q);
                int[] sizes = new int[] { 2000, 2000, 500 };
                for (int i = 0; i < 3; i++)
                {
                    Dictionary<string, object> b = Obj(Json.Parse(posts[i].Body));
                    Eq(i + 1, b["part"], "part");
                    Eq(3, b["parts"], "parts");
                    Eq(sizes[i], Arr(b["cards"]).Count, "cards in part " + (i + 1));
                }
                clock[0] = T0.AddSeconds(60);
                l.RunCycle(false);
                Eq(3, s.Count("POST"), "fingerprint advanced: nothing more is sent");
            }
            using (StubServer s = new StubServer())
            {
                int posts = 0;
                s.Handler = delegate(StubRequest rq, StubReply rp)
                {
                    if (rq.Method == "POST" && ++posts == 2) { rp.Status = 500; return; }
                    StubServer.DefaultHandler(rq, rp);
                };
                BtlockData data = Data(4500);
                DateTime[] clock = new DateTime[] { T0 };
                PollLoop l = Loop(s, delegate(DateTime n) { return data; }, clock);
                CycleResult r = l.RunCycle(false);
                Eq(2, r.ExitCode, "part 2 failed");
                Eq(2, s.Count("POST"), "stopped after the failing part");
                clock[0] = T0.AddSeconds(60);
                r = l.RunCycle(false);
                Eq(0, r.ExitCode, "second cycle succeeds");
                Eq(5, s.Count("POST"), "the fingerprint did not advance, so all 3 parts were sent again");
            }
        }

        private static void PollBadPayload()
        {
            using (StubServer s = new StubServer())
            {
                bool reject = true;
                s.Handler = delegate(StubRequest rq, StubReply rp)
                {
                    if (rq.Method == "POST" && reject) { rp.Status = 422; rp.Body = "{\"ok\":false,\"error\":\"bad_payload\",\"message\":\"nope\"}"; return; }
                    StubServer.DefaultHandler(rq, rp);
                };
                BtlockData data = Data(2);
                DateTime[] clock = new DateTime[] { T0 };
                PollLoop l = Loop(s, delegate(DateTime n) { return data; }, clock);
                CycleResult r = l.RunCycle(false);
                Eq(2, r.ExitCode, "422 is a server problem");
                Eq(1, s.Count("POST"), "one post");
                clock[0] = T0.AddSeconds(60);
                r = l.RunCycle(false);
                Eq(1, s.Count("POST"), "the same data is not sent again");
                reject = false;
                data = Data(3);
                clock[0] = T0.AddSeconds(120);
                r = l.RunCycle(false);
                Eq(2, s.Count("POST"), "changed data is tried again");
                Assert(r.Sent, "and accepted");
            }
        }

        // ---- Access database tests (need 32-bit PowerShell with ADOX to create a throwaway .mdb) ---------------------

        private static string Ps32()
        {
            string win = Environment.GetFolderPath(Environment.SpecialFolder.Windows);
            string a = Path.Combine(win, "SysWOW64\\WindowsPowerShell\\v1.0\\powershell.exe");
            if (File.Exists(a)) return a;
            string b = Path.Combine(win, "System32\\WindowsPowerShell\\v1.0\\powershell.exe");
            if (File.Exists(b) && IntPtr.Size == 4) return b;
            return null;
        }

        private static string TestFile(string name)
        {
            string exeDir = Path.GetDirectoryName(ServiceInstaller.ExePath);
            string[] places = new string[] { Path.Combine(exeDir, "..\\tests\\" + name), Path.Combine(exeDir, "tests\\" + name) };
            foreach (string p in places) if (File.Exists(p)) return Path.GetFullPath(p);
            return null;
        }

        private static string Q(string s)
        {
            return "\"" + s + "\"";
        }

        private static ProcessStartInfo PsInfo(string script, string args)
        {
            ProcessStartInfo psi = new ProcessStartInfo(Ps32(), "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File " + Q(script) + " " + args);
            psi.UseShellExecute = false;
            psi.RedirectStandardOutput = true;
            psi.RedirectStandardError = true;
            psi.CreateNoWindow = true;
            return psi;
        }

        private static string MakeDb(string name, string extra)
        {
            if (dbSkipReason != null) throw new SkipException(dbSkipReason);
            string script = TestFile("make-test-db.ps1");
            if (script == null || Ps32() == null)
            {
                dbSkipReason = "tests\\make-test-db.ps1 or 32-bit PowerShell not found next to the program";
                throw new SkipException(dbSkipReason);
            }
            string path = Path.Combine(work, name);
            using (Process p = Process.Start(PsInfo(script, "-OutPath " + Q(path) + " " + extra)))
            {
                string o = p.StandardOutput.ReadToEnd() + p.StandardError.ReadToEnd();
                if (!p.WaitForExit(90000)) { try { p.Kill(); } catch (Exception) { } throw new TestFailure("make-test-db.ps1 timed out"); }
                if (p.ExitCode == 2 || p.ExitCode == 3)
                {
                    dbSkipReason = "cannot create a test database here (32-bit PowerShell with ADOX/Jet is needed): " + Log.Short(o);
                    throw new SkipException(dbSkipReason);
                }
                if (p.ExitCode != 0) throw new TestFailure("make-test-db.ps1 failed (exit " + p.ExitCode + "): " + Log.Short(o));
            }
            return path;
        }

        private static string NormalDb()
        {
            if (normalDb == null) normalDb = MakeDb("normal.mdb", "");
            return normalDb;
        }

        private static DbSettings Db(string path)
        {
            DbSettings s = new DbSettings();
            s.Path = path;
            return s;
        }

        private static Card Find(BtlockData d, int no)
        {
            foreach (Card c in d.Cards) if (c.No == no) return c;
            return null;
        }

        private static void DbMessages()
        {
            Func<string, string> d = delegate(string raw) { return BtlockReader.Describe(new InvalidOperationException(raw)); };
            Assert(d("Not a valid password.").ToLowerInvariant().Contains("password"), "password hint");
            Assert(d("Could not use ''; file already in use.").Contains("locked by another program"), "in-use hint");
            Assert(d("Could not lock file.").Contains(".ldb"), "lock-file hint");
            Assert(d("Could not find file 'C:\\x\\btlock.mdb'.").Contains("not found"), "missing file hint");
            Assert(d("The 'Microsoft.Jet.OLEDB.4.0' provider is not registered on the local machine.").Contains("no Access database engine"), "provider hint");
            Assert(d("Unrecognized database format 'C:\\x.mdb'.").Contains("not an Access database"), "format hint");
            string other = d("Something unexpected happened.\r\nwith a second line");
            Eq("Something unexpected happened. with a second line", other, "unknown errors are passed on in one line");
            Assert(d(new string('x', 2000)).Length <= 300, "long messages are cut to 300 characters");
            Log.AddSecret(DbPw);
            try { Assert(d("The password " + DbPw + " is wrong").IndexOf(DbPw, StringComparison.Ordinal) < 0, "a registered secret survived in a database message"); }
            finally { Log.ClearSecrets(); }
        }

        private static void LogRotation()
        {
            string keepDir = ConfigStore.Dir;
            ConfigStore.SetDir(Path.Combine(work, "logrot"));
            try
            {
                string line = new string('r', 250);
                for (int i = 0; i < 24000; i++) Log.Info("rotation test line " + i + " " + line);     // about 6.5 MB
                string[] files = Directory.GetFiles(Log.Dir, "reader*.log");
                Eq(5, files.Length, "number of log files kept (reader.log + 4 older)");
                foreach (string f in files)
                    Assert(new FileInfo(f).Length <= 1024 * 1024 + 1024, "a log file is bigger than 1 MB: " + f);
                Assert(File.Exists(Path.Combine(Log.Dir, "reader.log")) && File.Exists(Path.Combine(Log.Dir, "reader.4.log")), "expected reader.log and reader.4.log");
                Assert(!File.Exists(Path.Combine(Log.Dir, "reader.5.log")), "more than 5 files are kept");
            }
            finally
            {
                ConfigStore.SetDir(keepDir);
            }
        }

        private static void MdbRead()
        {
            string db = NormalDb();
            DateTime now = DateTime.Now;
            BtlockData d = BtlockReader.ReadOnce(Db(db), now);
            Eq(7, d.Doors.Count, "doors");
            Eq(8, d.RowsRead, "rows read");
            Eq(6, d.Cards.Count, "cards inside the window");
            Eq(0, d.BadDates, "bad dates");
            Eq(0, d.SkippedRows, "skipped rows");
            Assert(Find(d, 850732411) == null, "the card with all dates NULL is outside the window");
            Assert(Find(d, 850700001) == null, "the 100+ days old card is outside the window");

            Card a = Find(d, 850732408);
            Assert(a != null, "card 850732408 missing");
            Eq("G", a.Type, "type");
            Eq("004002", a.DoorId, "door");
            Eq("rec", a.IssuerId, "issuer");
            Eq(0, a.Status, "status");
            Eq(now.Date.AddDays(9).AddHours(12).AddMinutes(30), a.End, "end time");
            Eq(now.Date.AddDays(-1).AddHours(10).AddMinutes(33).AddSeconds(32), a.Issued, "issued time");
            Assert(a.DisablerId == null && a.Disabled == null, "not disabled");
            Eq("FRONTDESK", a.Computer, "computer name");

            Card m = Find(d, 850732409);
            Assert(m != null && m.IssuerId == "MIT", "the MIT card");
            Card x = Find(d, 850732410);
            Assert(x != null && x.Status == 3 && x.DisablerId == "rec" && x.Disabled == now.Date.AddHours(8).AddMinutes(15), "the disabled card");
            Card n = Find(d, 850732412);
            Assert(n != null && n.Begin == null && n.End == null && n.Issued != null, "the card with NULL begin/end");
            Card old = Find(d, 850700002);
            Assert(old != null && old.DisablerId == "MIT", "old end time but disabled recently is included");
            Card staff = Find(d, 850732413);
            Assert(staff != null && staff.Type == "S" && staff.DoorId == null, "staff card without a door");
            Eq("004002,004003,004004", staff.InnerDoors, "inner doors of the staff card");
            Eq("005001", staff.CommonDoors, "common doors of the staff card");
            Assert(a.InnerDoors == null && a.CommonDoors == null, "a guest card lists no other doors");

            Door cafe = null, noName = null;
            foreach (Door dr in d.Doors) { if (dr.Id == "005001") cafe = dr; if (dr.Id == "005002") noName = dr; }
            Assert(cafe != null && cafe.Name == "Caf\u00e9 bar", "door name with an accent");
            Assert(noName != null && noName.Name == null, "door with a NULL name");
        }

        private static void MdbPayload()
        {
            BtlockData d = BtlockReader.ReadOnce(Db(NormalDb()), DateTime.Now);
            string json = Payload.Snapshot(DateTime.UtcNow, Payload.SortedDoors(d.Doors), Payload.SortedCards(d.Cards), 1, 1);
            foreach (string forbidden in new string[] { "FAKE-HOLDER", "FAKE-CID", "FAKE-HID", "FAKE-DOOR-DESC", "FAKE-STAFF", "holder", "card_id" })
                Assert(json.IndexOf(forbidden, StringComparison.Ordinal) < 0, "private data leaked into the payload: " + forbidden);
            Dictionary<string, object> root = Obj(Json.Parse(json));
            Eq(7, Arr(root["doors"]).Count, "doors in the payload");
            Eq(6, Arr(root["cards"]).Count, "cards in the payload");
            bool listed = false;
            foreach (object o in Arr(root["cards"]))
            {
                Dictionary<string, object> card = Obj(o);
                if (Convert.ToInt32(card["card_no"], CultureInfo.InvariantCulture) == 850732413) listed = (string)card["inner_doors"] == "004002,004003,004004" && (string)card["common_doors"] == "005001";
            }
            Assert(listed, "the door lists of the staff card are in the payload");
        }

        private static void MdbWithoutDoorLists()
        {
            // a BTLock version without the two door-list columns is still read, the cards just carry no lists
            string db = MakeDb("nolists.mdb", "-MissingColumn inner_doors");
            BtlockData d = BtlockReader.ReadOnce(Db(db), DateTime.Now);
            Eq(6, d.Cards.Count, "cards read without the inner_doors column");
            Card staff = Find(d, 850732413);
            Assert(staff != null && staff.InnerDoors == null && staff.CommonDoors == null, "no lists without the columns");
        }

        private static string Hash(string path)
        {
            using (SHA1 sha = SHA1.Create())
            using (FileStream fs = new FileStream(path, FileMode.Open, FileAccess.Read, FileShare.ReadWrite))
            {
                return Convert.ToBase64String(sha.ComputeHash(fs));
            }
        }

        private static void MdbReadOnly()
        {
            string db = NormalDb();
            string before = Hash(db);
            DateTime stamp = File.GetLastWriteTimeUtc(db);
            for (int i = 0; i < 3; i++) BtlockReader.ReadOnce(Db(db), DateTime.Now);
            Eq(before, Hash(db), "the database file changed while it was only read");
            Eq(stamp, File.GetLastWriteTimeUtc(db), "the modification time of the database changed");
            string ldb = Path.ChangeExtension(db, ".ldb");
            Assert(!File.Exists(ldb), "a lock file (.ldb) is left behind: a connection is still open");

            // an exclusive open only works when nobody else (not even a pooled connection of ours) has the file open
            OleDbConnection ex = new OleDbConnection("Provider=Microsoft.Jet.OLEDB.4.0;Data Source=" + db + ";Mode=Share Exclusive;");
            try { ex.Open(); }
            catch (Exception e) { throw new TestFailure("the database is still open after a read: " + Log.Short(e)); }
            finally { ex.Dispose(); }
        }

        private static void MdbMissingColumn()
        {
            string db = MakeDb("nocolumn.mdb", "-MissingColumn disabled_time");
            try
            {
                BtlockReader.ReadOnce(Db(db), DateTime.Now);
                throw new TestFailure("a missing column was not noticed");
            }
            catch (SchemaException ex)
            {
                Assert(ex.Message.Contains("disabled_time") && ex.Message.Contains("issuedcards"), "message does not name the table and column: " + ex.Message);
            }
            // retrying cannot help, so it must fail at once, not after the pauses
            int[] keepPauses = BtlockReader.RetryPausesMs;
            BtlockReader.RetryPausesMs = new int[] { 4000, 4000 };
            try
            {
                Stopwatch sw = Stopwatch.StartNew();
                try { BtlockReader.ReadWithRetry(Db(db), DateTime.Now, null); throw new TestFailure("no error"); }
                catch (SchemaException) { }
                Assert(sw.ElapsedMilliseconds < 3000, "a schema problem must not be retried (took " + sw.ElapsedMilliseconds + " ms)");
            }
            finally
            {
                BtlockReader.RetryPausesMs = keepPauses;
            }
            DbTestResult t = BtlockReader.Test(Db(db));
            Assert(!t.Ok && t.Message.Contains("disabled_time"), "Test database text: " + t.Message);
        }

        private static void MdbErrors()
        {
            string db = NormalDb();
            DbTestResult ok = BtlockReader.Test(Db(db));
            Assert(ok.Ok, "Test database failed: " + ok.Message);
            Eq("OK: 7 doors, 8 cards on file.", ok.Message, "Test database text");

            DbTestResult missing = BtlockReader.Test(Db(Path.Combine(work, "nothing-here.mdb")));
            Assert(!missing.Ok && missing.Message.Contains("not found"), "missing file: " + missing.Message);
            try { BtlockReader.ReadWithRetry(Db(Path.Combine(work, "nothing-here.mdb")), DateTime.Now, null); throw new TestFailure("no error"); }
            catch (DatabaseException) { }

            string pw = MakeDb("password.mdb", "-Password " + Q(DbPw));
            DbTestResult noPw = BtlockReader.Test(Db(pw));
            Assert(!noPw.Ok && noPw.Message.ToLowerInvariant().Contains("password"), "no password given: " + noPw.Message);
            DbSettings wrong = Db(pw); wrong.Password = "wrong-" + DbPw;
            DbTestResult badPw = BtlockReader.Test(wrong);
            Assert(!badPw.Ok && badPw.Message.ToLowerInvariant().Contains("password"), "wrong password: " + badPw.Message);
            Assert(badPw.Message.IndexOf(DbPw, StringComparison.Ordinal) < 0, "the password appears in the message");
            DbSettings right = Db(pw); right.Password = DbPw;
            DbTestResult good = BtlockReader.Test(right);
            Assert(good.Ok, "right password: " + good.Message);
            BtlockData d = BtlockReader.ReadWithRetry(right, DateTime.Now, null);
            Eq(6, d.Cards.Count, "cards read with the password");

            // a file that is not a database
            string junk = Path.Combine(work, "junk.mdb");
            File.WriteAllText(junk, "this is not an access database");
            DbTestResult j = BtlockReader.Test(Db(junk));
            Assert(!j.Ok && j.Message.Length > 10, "junk file: " + j.Message);
        }

        private class Holder : IDisposable
        {
            public Process P;
            public string Release;
            public void Dispose()
            {
                try { File.WriteAllText(Release, "go"); } catch (Exception) { }
                try
                {
                    if (!P.WaitForExit(20000)) P.Kill();
                }
                catch (Exception) { }
                P.Dispose();
            }
        }

        private static Holder Hold(string db, string mode, string tag)
        {
            string script = TestFile("hold-db-open.ps1");
            if (script == null) throw new SkipException("tests\\hold-db-open.ps1 not found");
            string ready = Path.Combine(work, tag + ".ready");
            Holder h = new Holder();
            h.Release = Path.Combine(work, tag + ".release");
            h.P = Process.Start(PsInfo(script, "-DbPath " + Q(db) + " -Mode " + mode + " -ReadyFile " + Q(ready) + " -ReleaseFile " + Q(h.Release) + " -MaxSeconds 60"));
            DateTime end = DateTime.UtcNow.AddSeconds(30);
            while (!File.Exists(ready) && DateTime.UtcNow < end && !h.P.HasExited) Thread.Sleep(100);
            if (!File.Exists(ready))
            {
                string o = "";
                try { if (h.P.HasExited) o = h.P.StandardOutput.ReadToEnd() + h.P.StandardError.ReadToEnd(); } catch (Exception) { }
                h.Dispose();
                throw new TestFailure("the helper process could not open the database: " + Log.Short(o));
            }
            return h;
        }

        private static void MdbHeldShared()
        {
            string db = MakeDb("held.mdb", "");
            using (Holder h = Hold(db, "Shared", "shared"))
            {
                BtlockData d = BtlockReader.ReadWithRetry(Db(db), DateTime.Now, null);
                Eq(6, d.Cards.Count, "cards while another process has the file open");
                Eq(7, d.Doors.Count, "doors while another process has the file open");
            }
            using (Holder h = Hold(db, "SharedWithTx", "tx"))
            {
                BtlockData d = BtlockReader.ReadWithRetry(Db(db), DateTime.Now, null);
                Eq(6, d.Cards.Count, "cards while another process holds an uncommitted change");
            }
        }

        private static void MdbHeldExclusive()
        {
            string db = MakeDb("excl.mdb", "");
            using (Holder h = Hold(db, "Exclusive", "excl"))
            {
                Stopwatch sw = Stopwatch.StartNew();
                string text = null;
                try { BtlockReader.ReadWithRetry(Db(db), DateTime.Now, null); }
                catch (DatabaseException ex) { text = ex.Message; }
                Assert(text != null, "reading an exclusively opened database must fail");
                Assert(text.ToLowerInvariant().Contains("locked") || text.ToLowerInvariant().Contains("exclusive"), "the message does not say what is wrong: " + text);
                Assert(text.Length <= 300, "message too long");
                Assert(sw.ElapsedMilliseconds >= 100, "no pause between the attempts (took " + sw.ElapsedMilliseconds + " ms)");
                DbTestResult t = BtlockReader.Test(Db(db));
                Assert(!t.Ok && t.Message.Length > 10, "Test database while locked: " + t.Message);
            }
            BtlockData d = BtlockReader.ReadWithRetry(Db(db), DateTime.Now, null);
            Eq(6, d.Cards.Count, "reading works after the lock is released");
        }

        private static void ServiceLoopCheck()
        {
            string db = NormalDb();
            using (StubServer s = new StubServer())
            {
                AppConfig cfg = new AppConfig();
                cfg.ServerUrl = s.Url;
                cfg.Token = Token;
                cfg.DbPath = db;
                string keepDir = ConfigStore.Dir;
                ConfigStore.SetDir(Path.Combine(work, "svc"));
                // The real service class, started and stopped the way the Service Control Manager does it, but without installing anything.
                ReaderService svc = new ReaderService();
                MethodInfo onStart = typeof(ReaderService).GetMethod("OnStart", BindingFlags.NonPublic | BindingFlags.Instance);
                MethodInfo onStop = typeof(ReaderService).GetMethod("OnStop", BindingFlags.NonPublic | BindingFlags.Instance);
                bool started = false;
                try
                {
                    Eq("DoorCardsReader", svc.ServiceName, "service name");
                    Assert(svc.CanStop, "the service must be stoppable");
                    ConfigStore.Save(cfg);
                    onStart.Invoke(svc, new object[] { new string[0] });
                    started = true;
                    DateTime end = DateTime.UtcNow.AddSeconds(20);
                    while (s.Count("POST") == 0 && DateTime.UtcNow < end) Thread.Sleep(100);
                    Assert(s.Count("POST") >= 1, "the service did not deliver anything within 20 seconds");
                    Dictionary<string, object> b = Obj(Json.Parse(s.Last("POST").Body));
                    Eq(6, Arr(b["cards"]).Count, "cards delivered by the service");
                    Eq("Bearer " + Token, s.Last("POST").Auth, "token used by the service");
                    Stopwatch sw = Stopwatch.StartNew();
                    onStop.Invoke(svc, null);
                    started = false;
                    Assert(sw.ElapsedMilliseconds < 3000, "stopping took " + sw.ElapsedMilliseconds + " ms");
                }
                finally
                {
                    if (started) { try { onStop.Invoke(svc, null); } catch (Exception) { } }
                    ConfigStore.SetDir(keepDir);
                    Log.ClearSecrets();
                }

                // a service started before anything is configured must not crash: it waits, logs one clear line, and still stops quickly
                string emptyDir = Path.Combine(work, "svc-empty");
                ConfigStore.SetDir(emptyDir);
                ReaderService idle = new ReaderService();
                int before = s.Requests.Count;
                bool idleStarted = false;
                try
                {
                    onStart.Invoke(idle, new object[] { new string[0] });
                    idleStarted = true;
                    Thread.Sleep(1500);
                    Eq(before, s.Requests.Count, "an unconfigured service must not contact the server");
                    Stopwatch sw2 = Stopwatch.StartNew();
                    onStop.Invoke(idle, null);
                    idleStarted = false;
                    Assert(sw2.ElapsedMilliseconds < 3000, "stopping the idle service took " + sw2.ElapsedMilliseconds + " ms");
                    string logText = File.ReadAllText(Path.Combine(emptyDir, "logs\\reader.log"));
                    Assert(logText.Contains("Settings problem") && logText.Contains("Service stopped"), "the idle service did not log what is missing");
                }
                finally
                {
                    if (idleStarted) { try { onStop.Invoke(idle, null); } catch (Exception) { } }
                    ConfigStore.SetDir(keepDir);
                }
            }
        }

        // ---- the setup screen, driven through its own buttons ---------------------------------------------------------

        private static T Ctl<T>(object form, string field) where T : class
        {
            FieldInfo fi = form.GetType().GetField(field, BindingFlags.NonPublic | BindingFlags.Instance);
            if (fi == null) throw new TestFailure("setup screen has no control called " + field);
            return (T)fi.GetValue(form);
        }

        private static void Pump(Func<bool> done, int ms)
        {
            DateTime end = DateTime.UtcNow.AddMilliseconds(ms);
            while (!done() && DateTime.UtcNow < end)
            {
                Application.DoEvents();
                Thread.Sleep(20);
            }
            Application.DoEvents();
        }

        private static SetupForm OpenForm()
        {
            try { Application.SetCompatibleTextRenderingDefault(false); } catch (InvalidOperationException) { }
            SetupForm f;
            try
            {
                f = new SetupForm();
                f.StartPosition = FormStartPosition.Manual;
                f.Location = new System.Drawing.Point(-20000, -20000);
                f.Show();
                Application.DoEvents();
            }
            catch (Exception ex)
            {
                throw new SkipException("cannot open a window in this session: " + Log.Short(ex));
            }
            return f;
        }

        private static void SetupScreenCheck()
        {
            string db = NormalDb();
            string keepDir = ConfigStore.Dir;
            ConfigStore.SetDir(Path.Combine(work, "setupcfg"));
            SetupForm.SilentForTests = true;
            try
            {
                using (StubServer s = new StubServer())
                {
                    s.Handler = delegate(StubRequest rq, StubReply rp)
                    {
                        if (rq.Auth != "Bearer " + Token) { rp.Status = 401; rp.Body = "{\"ok\":false,\"error\":\"bad_token\"}"; return; }
                        StubServer.DefaultHandler(rq, rp);
                    };
                    using (SetupForm f = OpenForm())
                    {
                        TextBox server = Ctl<TextBox>(f, "tbServer"), token = Ctl<TextBox>(f, "tbToken"), dbPath = Ctl<TextBox>(f, "tbDbPath");
                        Button testServer = Ctl<Button>(f, "btnTestServer"), testDb = Ctl<Button>(f, "btnTestDb");
                        Button save = Ctl<Button>(f, "btnSave"), saveInstall = Ctl<Button>(f, "btnSaveInstall");
                        Label lblServer = Ctl<Label>(f, "lblServerResult"), lblDb = Ctl<Label>(f, "lblDbResult");
                        RadioButton rbSql = Ctl<RadioButton>(f, "rbSql");
                        Func<Button, Label, bool> finished = delegate(Button b, Label l) { return b.Enabled && l.Text != "Testing..." && l.Text.Length > 0; };

                        Assert(!rbSql.Enabled && rbSql.Text.Contains("not built yet"), "SQL Server must be shown disabled with 'not built yet'");
                        Assert(!save.Enabled && !saveInstall.Enabled, "Save must start locked");

                        server.Text = "http://hotel.example.com";
                        token.Text = Token;
                        dbPath.Text = db;
                        testServer.PerformClick();
                        Pump(delegate { return finished(testServer, lblServer); }, 15000);
                        Assert(lblServer.Text.Contains("https://"), "a plain http address must be refused in the screen: " + lblServer.Text);
                        Assert(!save.Enabled, "Save unlocked after a failed test");

                        server.Text = s.Url;
                        token.Text = "not-the-token";
                        testServer.PerformClick();
                        Pump(delegate { return finished(testServer, lblServer); }, 15000);
                        Assert(lblServer.Text.Contains("refused the token"), "bad token text: " + lblServer.Text);
                        Assert(!save.Enabled, "Save unlocked after a bad token");

                        token.Text = Token;
                        testServer.PerformClick();
                        Pump(delegate { return finished(testServer, lblServer); }, 15000);
                        Assert(lblServer.Text.StartsWith("OK") && lblServer.Text.Contains("Front desk PC") && lblServer.Text.Contains("Africa/Kinshasa"), "server test text: " + lblServer.Text);
                        Assert(!save.Enabled && !saveInstall.Enabled, "Save unlocked with only the server tested");

                        dbPath.Text = Path.Combine(work, "nothing-here.mdb");
                        testDb.PerformClick();
                        Pump(delegate { return finished(testDb, lblDb); }, 15000);
                        Assert(lblDb.Text.Contains("not found"), "missing file text: " + lblDb.Text);
                        Assert(!save.Enabled, "Save unlocked after a failed database test");

                        dbPath.Text = db;
                        testDb.PerformClick();
                        Pump(delegate { return finished(testDb, lblDb); }, 15000);
                        Eq("OK: 7 doors, 8 cards on file.", lblDb.Text, "database test text");
                        Assert(save.Enabled && saveInstall.Enabled, "Save must unlock after both tests passed");

                        server.Text = server.Text + "/";
                        Assert(!save.Enabled, "changing a field after the test must lock Save again");
                        testServer.PerformClick();
                        Pump(delegate { return finished(testServer, lblServer); }, 15000);
                        Assert(lblServer.Text.StartsWith("OK"), "server retest: " + lblServer.Text);
                        Assert(save.Enabled, "Save did not unlock after the server was tested again (the database result is still valid)");

                        Assert(!ConfigStore.Exists(), "nothing may be saved before Save is clicked");
                        save.PerformClick();
                        Assert(ConfigStore.Exists(), "Save did not write config.dat");
                        AppConfig c = ConfigStore.Load();
                        Eq(s.Url, c.ServerUrl, "saved server");
                        Eq(Token, c.Token, "saved token");
                        Eq(db, c.DbPath, "saved database");
                        Eq("", c.DbPassword, "saved password");
                        Assert(SetupForm.LastMessage.StartsWith("Saved"), "no confirmation: " + SetupForm.LastMessage);
                        Eq("", token.Text, "the token box must be emptied after saving");
                    }

                    // second visit: the saved token and password are never shown, but the saved token is used when the box is empty
                    using (SetupForm f2 = OpenForm())
                    {
                        Eq("", Ctl<TextBox>(f2, "tbToken").Text, "token box on re-open");
                        Eq("", Ctl<TextBox>(f2, "tbDbPassword").Text, "password box on re-open");
                        Eq(s.Url, Ctl<TextBox>(f2, "tbServer").Text, "server address pre-filled");
                        Assert(Ctl<Label>(f2, "lblTokenHint").Text.Contains("Leave empty to keep"), "hint about keeping the saved token");
                        Assert(Ctl<Label>(f2, "lblExisting").Text.Contains("saved setup exists"), "existing setup is not announced");
                        Button ts = Ctl<Button>(f2, "btnTestServer");
                        Label ls = Ctl<Label>(f2, "lblServerResult");
                        ts.PerformClick();
                        Pump(delegate { return ts.Enabled && ls.Text != "Testing..." && ls.Text.Length > 0; }, 15000);
                        Assert(ls.Text.StartsWith("OK"), "testing with the saved token: " + ls.Text);
                    }
                }
            }
            finally
            {
                SetupForm.SilentForTests = false;
                ConfigStore.SetDir(keepDir);
                Log.ClearSecrets();
            }
        }

        // ---- log -------------------------------------------------------------------------------------------------

        private static void LogScrub()
        {
            Log.AddSecret(Token);
            try
            {
                Log.Error("something failed for " + Token + " and again " + Token);
                string last = null;
                foreach (string line in File.ReadAllLines(Log.CurrentFile)) if (line.Contains("something failed")) last = line;
                Assert(last != null, "the test line was not written");
                Assert(last.IndexOf(Token, StringComparison.Ordinal) < 0, "the token reached the log file");
                Assert(last.Contains("***"), "the secret was not replaced by ***");
            }
            finally
            {
                Log.ClearSecrets();
            }
        }

        private static void LogHasNoSecrets()
        {
            Assert(Directory.Exists(Log.Dir), "no log folder was created");
            int lines = 0;
            foreach (string f in Directory.GetFiles(Log.Dir, "*.log"))
            {
                foreach (string line in File.ReadAllLines(f))
                {
                    lines++;
                    foreach (string secret in new string[] { Token, CfgToken, DbPw })
                        Assert(line.IndexOf(secret, StringComparison.Ordinal) < 0, "a secret is in the log: " + line.Substring(0, Math.Min(60, line.Length)));
                    Assert(line.IndexOf("Bearer ", StringComparison.OrdinalIgnoreCase) < 0, "an Authorization header is in the log");
                    Assert(line.IndexOf("FAKE-HOLDER", StringComparison.Ordinal) < 0, "card data is in the log");
                }
            }
            Assert(lines > 5, "the log is suspiciously empty (" + lines + " lines)");
        }
    }
}
