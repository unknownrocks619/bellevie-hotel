using System;
using System.Collections.Generic;
using System.Globalization;
using System.IO;
using System.Text;
using System.Threading;

namespace DoorCardsReader
{
    internal class CycleResult
    {
        public int ExitCode;          // 0 fine, 1 database problem, 2 server problem
        public string Outcome = "";   // one short line for the console
        public int Doors;
        public int Cards;
        public int RowsRead;
        public int Bytes;
        public int Requests;
        public bool Sent;             // something was accepted by the server
        public bool Dumped;           // written to a file instead of sent
        public bool Skipped;          // nothing to do this time
    }

    /// <summary>
    /// One poll cycle: read BTLock (read only), compare with what was last sent, send a snapshot, a heartbeat or an error report.
    /// The Windows service and "--once" share this code. State is kept in memory only.
    /// </summary>
    internal class PollLoop
    {
        public readonly AppConfig Cfg;
        public Func<DateTime, BtlockData> Reader;
        public Func<DateTime> UtcNow = delegate { return DateTime.UtcNow; };
        public string DumpPath;

        private readonly WaitHandle stop;
        private int intervalSeconds = App.DefaultIntervalSeconds;
        private DateTime lastPingUtc = DateTime.MinValue;
        private string lastFingerprint;
        private string rejectedFingerprint;
        private DateTime lastSentUtc = DateTime.MinValue;
        private DateTime lastErrorSentUtc = DateTime.MinValue;
        private DateTime authBlockedUntilUtc = DateTime.MinValue;
        private readonly Dictionary<string, string> states = new Dictionary<string, string>();

        public PollLoop(AppConfig cfg, WaitHandle stopSignal)
        {
            Cfg = cfg;
            stop = stopSignal;
            DbSettings db = cfg.ToDbSettings();
            Reader = delegate(DateTime nowLocal) { return BtlockReader.ReadWithRetry(db, nowLocal, stop); };
        }

        public int IntervalSeconds { get { return intervalSeconds; } }

        /// <summary>How long to wait before the next cycle (slower while the server refuses the token).</summary>
        public int WaitSeconds()
        {
            if (authBlockedUntilUtc > UtcNow()) return Math.Max(intervalSeconds, App.AuthRetryEverySeconds);
            return intervalSeconds;
        }

        // ---- small helpers ---------------------------------------------------------------------------------

        /// <summary>Remembers a state and returns the previous one (null the first time). Used to log once per change, not every cycle.</summary>
        private string SetState(string key, string value)
        {
            string prev;
            if (!states.TryGetValue(key, out prev)) prev = null;
            states[key] = value;
            return prev;
        }

        private bool Stopping()
        {
            return stop != null && stop.WaitOne(0);
        }

        // ---- ping ------------------------------------------------------------------------------------------

        private void PingIfDue(DateTime nowUtc)
        {
            if ((nowUtc - lastPingUtc).TotalSeconds < App.PingEverySeconds) return;
            lastPingUtc = nowUtc;
            PingResult p = ServerClient.Ping(Cfg.ServerUrl, Cfg.Token);
            if (p.Ok)
            {
                intervalSeconds = p.IntervalSeconds;
                string okState = "ok:" + p.IntervalSeconds.ToString(CultureInfo.InvariantCulture);
                if (SetState("ping", okState) != okState)
                    Log.Info("Server contacted (" + p.Name + "); it asks for a check every " + p.IntervalSeconds + " seconds.");
                return;
            }
            // keep the last known interval; try the ping again in 5 minutes
            lastPingUtc = nowUtc.AddSeconds(-(App.PingEverySeconds - App.AuthRetryEverySeconds));
            string before = SetState("ping", "fail:" + p.Outcome);
            if (before != "fail:" + p.Outcome) Log.Warn("Server check failed: " + p.Message);
            if (p.Outcome == Outcome.BadToken || p.Outcome == Outcome.SwitchedOff) authBlockedUntilUtc = nowUtc.AddSeconds(App.AuthRetryEverySeconds);
        }

        // ---- server answers --------------------------------------------------------------------------------

        /// <summary>Handles one HTTP answer. Returns true when the server accepted the request.</summary>
        private bool Accepted(HttpResult r, DateTime nowUtc, CycleResult cr)
        {
            if (r.Outcome == Outcome.Ok)
            {
                string prev = SetState("server", "ok");
                if (prev != null && prev != "ok") Log.Info("The server is reachable again.");
                return true;
            }
            string state;
            switch (r.Outcome)
            {
                case Outcome.BadToken:
                    authBlockedUntilUtc = nowUtc.AddSeconds(App.AuthRetryEverySeconds);
                    state = "bad_token";
                    if (SetState("server", state) != state)
                        Log.Error("The server refused the device token (HTTP 401). The token may be wrong or revoked: fix it in the setup screen. The program keeps running and tries again every 5 minutes.");
                    break;
                case Outcome.SwitchedOff:
                    authBlockedUntilUtc = nowUtc.AddSeconds(App.AuthRetryEverySeconds);
                    state = "switched_off";
                    if (SetState("server", state) != state)
                        Log.Error("The server says door cards are switched off (HTTP 403). The program keeps running and tries again every 5 minutes.");
                    break;
                case Outcome.NotStarted:
                    authBlockedUntilUtc = nowUtc.AddSeconds(App.AuthRetryEverySeconds);
                    state = "not_started";
                    if (SetState("server", state) != state)
                        Log.Warn("The server has not started the integration for this reader yet (HTTP 409): nothing is accepted until someone presses Start integration (Door cards > Set up). The program keeps running and tries again every 5 minutes.");
                    break;
                case Outcome.BadPayload:
                    state = "bad_payload";
                    Log.Error("The server rejected the data (HTTP 422): this is a program bug. " + r.Message + " The same data will not be sent again.");
                    break;
                default:
                    state = "error:" + r.Message;
                    if (SetState("server", state) != state) Log.Warn("Cannot deliver to the server: " + r.Message + " The data is kept and sent again next cycle.");
                    break;
            }
            if (cr.ExitCode == 0) cr.ExitCode = 2;
            if (cr.Outcome.Length == 0) cr.Outcome = r.Message;
            return false;
        }

        // ---- the cycle -------------------------------------------------------------------------------------

        public CycleResult RunCycle(bool once)
        {
            CycleResult cr = new CycleResult();
            DateTime nowUtc = UtcNow();
            bool dump = !string.IsNullOrEmpty(DumpPath);

            if (!once && !dump)
            {
                if (authBlockedUntilUtc > nowUtc)
                {
                    cr.Skipped = true;
                    cr.Outcome = "waiting: the server refused the token, next try in a few minutes";
                    return cr;
                }
                PingIfDue(nowUtc);
                if (authBlockedUntilUtc > nowUtc)
                {
                    cr.Skipped = true;
                    cr.Outcome = "waiting: the server refused the token, next try in a few minutes";
                    return cr;
                }
            }

            BtlockData data;
            try
            {
                data = Reader(nowUtc.ToLocalTime());
            }
            catch (Exception ex)
            {
                if (Stopping())
                {
                    cr.Skipped = true;
                    cr.Outcome = "stopping";
                    return cr;
                }
                return DatabaseProblem(BtlockReader.Describe(ex), once, dump, nowUtc, cr);
            }

            string prevDb = SetState("db", "ok");
            if (prevDb != null && prevDb != "ok") Log.Info("The BTLock database can be read again.");
            if (data.BadDates > 0 || data.SkippedRows > 0)
            {
                string note = data.BadDates + " date value(s) could not be understood (left empty) and " + data.SkippedRows + " row(s) were unusable.";
                if (SetState("quality", note) != note) Log.Warn(note);
            }

            List<Door> doors = Payload.SortedDoors(data.Doors);
            List<Card> cards = Payload.SortedCards(data.Cards);
            string fp = Payload.Fingerprint(doors, cards);
            cr.Doors = doors.Count;
            cr.Cards = cards.Count;
            cr.RowsRead = data.RowsRead;

            if (dump)
            {
                string pretty = Json.Pretty(Payload.Snapshot(nowUtc, doors, cards, 1, 1));
                File.WriteAllText(DumpPath, pretty, new UTF8Encoding(false));
                cr.Dumped = true;
                cr.Bytes = pretty.Length;
                cr.Outcome = "payload written to " + DumpPath + " (nothing was sent)";
                return cr;
            }

            if (fp != lastFingerprint)
            {
                if (fp == rejectedFingerprint)
                {
                    cr.Skipped = true;
                    cr.Outcome = "the server rejected this exact data before (HTTP 422); waiting for a change";
                    return cr;
                }
                List<List<Card>> parts = Payload.Split(cards);
                for (int i = 0; i < parts.Count; i++)
                {
                    if (i > 0 && Stopping()) { cr.Skipped = true; cr.Outcome = "stopping"; return cr; }
                    string json = Payload.Snapshot(UtcNow(), doors, parts[i], i + 1, parts.Count);
                    HttpResult r = ServerClient.Post(Cfg.ServerUrl, Cfg.Token, ServerClient.SnapshotPath, json);
                    cr.Requests++;
                    cr.Bytes += r.BytesSent;
                    if (!Accepted(r, nowUtc, cr))
                    {
                        if (r.Outcome == Outcome.BadPayload) rejectedFingerprint = fp;
                        return cr;     // the fingerprint does not advance: everything is sent again next cycle
                    }
                }
                lastFingerprint = fp;
                rejectedFingerprint = null;
                lastSentUtc = UtcNow();
                cr.Sent = true;
                cr.Outcome = "sent " + doors.Count + " doors and " + cards.Count + " cards in " + parts.Count + " request(s)";
                Log.Info("Sent " + doors.Count + " doors and " + cards.Count + " cards (" + parts.Count + " request(s)).");
            }
            else if ((nowUtc - lastSentUtc).TotalSeconds >= App.HeartbeatEverySeconds)
            {
                string json = Payload.Heartbeat(UtcNow());
                HttpResult r = ServerClient.Post(Cfg.ServerUrl, Cfg.Token, ServerClient.SnapshotPath, json);
                cr.Requests++;
                cr.Bytes += r.BytesSent;
                if (r.Outcome == Outcome.BadPayload) lastSentUtc = nowUtc;   // a bug: do not hammer the server
                if (!Accepted(r, nowUtc, cr)) return cr;
                lastSentUtc = UtcNow();
                cr.Sent = true;
                cr.Outcome = "heartbeat sent (nothing changed)";
            }
            else
            {
                cr.Skipped = true;
                cr.Outcome = "nothing changed";
            }
            return cr;
        }

        private CycleResult DatabaseProblem(string text, bool once, bool dump, DateTime nowUtc, CycleResult cr)
        {
            string state = "error:" + text;
            if (SetState("db", state) != state) Log.Error("Cannot read the BTLock database: " + text);
            lastFingerprint = null;          // send everything again as soon as the database can be read
            cr.ExitCode = 1;
            cr.Outcome = "database problem: " + text;
            if (dump) return cr;

            if (once || (nowUtc - lastErrorSentUtc).TotalSeconds >= App.ErrorReportEverySeconds)
            {
                string json = Payload.ErrorReport(UtcNow(), text);
                HttpResult r = ServerClient.Post(Cfg.ServerUrl, Cfg.Token, ServerClient.SnapshotPath, json);
                cr.Requests++;
                cr.Bytes += r.BytesSent;
                if (Accepted(r, nowUtc, cr))
                {
                    lastErrorSentUtc = nowUtc;
                    lastSentUtc = UtcNow();
                }
            }
            return cr;
        }
    }
}
