using System;
using System.Collections.Generic;
using System.Data.OleDb;
using System.Globalization;
using System.IO;
using System.Text;
using System.Threading;

namespace DoorCardsReader
{
    internal class DbSettings
    {
        public string Path = "";
        public string Password = "";
    }

    /// <summary>The database could not be read (locked, missing, wrong password ...). The message is short and safe to log.</summary>
    internal class DatabaseException : Exception
    {
        public DatabaseException(string message) : base(message) { }
    }

    /// <summary>The database opens but is not what we expect (missing table or column). Retrying cannot help.</summary>
    internal class SchemaException : Exception
    {
        public SchemaException(string message) : base(message) { }
    }

    internal class DbTestResult
    {
        public bool Ok;
        public int Doors;
        public int Cards;
        public string Message = "";
    }

    /// <summary>
    /// READ-ONLY access to BTLock's Access database. The connection is opened with Mode=Read, every statement goes through
    /// ReadOnlyGuard, only the allow-listed columns of the two allow-listed tables are ever selected, and the connection
    /// is closed again as soon as the data is read.
    /// </summary>
    internal static class BtlockReader
    {
        /// <summary>Pauses between the attempts inside one cycle: 3 attempts, 2 s then 4 s apart (tests shorten it).</summary>
        public static int[] RetryPausesMs = new int[] { 2000, 4000 };

        // ---- the single place where a command is created ---------------------------------------------------

        private static OleDbCommand Command(OleDbConnection con, string sql)
        {
            string safe = ReadOnlyGuard.Check(sql);
            OleDbCommand cmd = new OleDbCommand(safe, con);
            cmd.CommandType = System.Data.CommandType.Text;
            cmd.CommandTimeout = 30;
            return cmd;
        }

        // ---- connection ----------------------------------------------------------------------------------

        private static string[] ProvidersFor(string path)
        {
            string ext = System.IO.Path.GetExtension(path ?? "").ToLowerInvariant();
            if (ext == ".accdb") return new string[] { "Microsoft.ACE.OLEDB.12.0", "Microsoft.ACE.OLEDB.16.0" };
            return new string[] { "Microsoft.Jet.OLEDB.4.0", "Microsoft.ACE.OLEDB.12.0", "Microsoft.ACE.OLEDB.16.0" };
        }

        private static string Q(string v)
        {
            if (v.IndexOfAny(new char[] { ';', '=', '"', '\'' }) < 0 && v == v.Trim()) return v;
            if (v.IndexOf('"') >= 0) return "'" + v.Replace("'", "''") + "'";
            return "\"" + v + "\"";
        }

        public static string BuildConnectionString(string provider, DbSettings s)
        {
            StringBuilder sb = new StringBuilder();
            sb.Append("Provider=").Append(provider).Append(';');
            sb.Append("Data Source=").Append(Q(s.Path)).Append(';');
            sb.Append("Mode=Read;");                    // read-only open
            sb.Append("OLE DB Services=-4;");           // no connection pooling: Close() really closes the file
            sb.Append("Persist Security Info=False;");
            if (!string.IsNullOrEmpty(s.Password)) sb.Append("Jet OLEDB:Database Password=").Append(Q(s.Password)).Append(';');
            return sb.ToString();
        }

        private static OleDbConnection Open(DbSettings s)
        {
            if (s == null || string.IsNullOrEmpty(s.Path)) throw new DatabaseException("No database file is chosen.");
            if (!File.Exists(s.Path)) throw new DatabaseException("The database file was not found: " + s.Path);
            Exception last = null;
            foreach (string provider in ProvidersFor(s.Path))
            {
                OleDbConnection con = new OleDbConnection(BuildConnectionString(provider, s));
                try
                {
                    con.Open();
                    return con;
                }
                catch (InvalidOperationException ex)
                {
                    // "provider is not registered on the local machine": try the next provider
                    con.Dispose();
                    last = ex;
                }
                catch
                {
                    con.Dispose();
                    throw;
                }
            }
            throw new DatabaseException("This PC has no Access database engine for this kind of file. " + Log.Short(last));
        }

        // ---- schema ----------------------------------------------------------------------------------------

        /// <summary>Checks that every required column exists and returns the names of all the columns the table has.</summary>
        private static List<string> CheckColumns(OleDbConnection con, string table, string probeSql, string[] required)
        {
            List<string> have = new List<string>();
            try
            {
                using (OleDbCommand cmd = Command(con, probeSql))
                using (OleDbDataReader r = cmd.ExecuteReader())
                {
                    for (int i = 0; i < r.FieldCount; i++) have.Add(r.GetName(i));
                }
            }
            catch (OleDbException ex)
            {
                string m = ex.Message ?? "";
                if (ex.ErrorCode == unchecked((int)0x80040E37) || m.IndexOf("find the input table", StringComparison.OrdinalIgnoreCase) >= 0)
                    throw new SchemaException("The table '" + table + "' was not found in this database. Is this really BTLock's database file?");
                throw;
            }
            List<string> missing = new List<string>();
            foreach (string col in required)
            {
                bool found = false;
                foreach (string h in have)
                {
                    if (string.Equals(h, col, StringComparison.OrdinalIgnoreCase)) { found = true; break; }
                }
                if (!found) missing.Add(col);
            }
            if (missing.Count > 0)
                throw new SchemaException("The table '" + table + "' is missing the column(s): " + string.Join(", ", missing.ToArray()) + ". Is this really BTLock's database file?");
            return have;
        }

        private static bool HasAll(List<string> have, string[] columns)
        {
            foreach (string col in columns)
            {
                bool found = false;
                foreach (string h in have)
                {
                    if (string.Equals(h, col, StringComparison.OrdinalIgnoreCase)) { found = true; break; }
                }
                if (!found) return false;
            }
            return true;
        }

        // ---- reading ---------------------------------------------------------------------------------------

        private static string Txt(object v)
        {
            if (v == null || v is DBNull) return null;
            string s = Convert.ToString(v, CultureInfo.InvariantCulture);
            if (s == null) return null;
            s = s.Trim();
            return s.Length == 0 ? null : s;
        }

        private static bool TryInt(object v, out int n)
        {
            n = 0;
            if (v == null || v is DBNull) return false;
            try
            {
                n = Convert.ToInt32(v, CultureInfo.InvariantCulture);
                return true;
            }
            catch (Exception)
            {
                return false;
            }
        }

        /// <summary>One attempt: open, check the columns, read, close.</summary>
        public static BtlockData ReadOnce(DbSettings s, DateTime nowLocal)
        {
            BtlockData data = new BtlockData();
            DateTime windowStart = nowLocal.Date.AddDays(-App.WindowDays);
            try
            {
                using (OleDbConnection con = Open(s))
                {
                    CheckColumns(con, ReadOnlyGuard.TableDoors, ReadOnlyGuard.SqlProbeDoors, ReadOnlyGuard.DoorColumns);
                    List<string> cardColumns = CheckColumns(con, ReadOnlyGuard.TableCards, ReadOnlyGuard.SqlProbeCards, ReadOnlyGuard.CardColumns);
                    bool lists = HasAll(cardColumns, ReadOnlyGuard.OptionalCardColumns);   // the door lists are a bonus: without them a card is read as before

                    using (OleDbCommand cmd = Command(con, ReadOnlyGuard.SqlDoors))
                    using (OleDbDataReader r = cmd.ExecuteReader())
                    {
                        while (r.Read())
                        {
                            Door d = new Door();
                            d.Id = Txt(r.GetValue(0));
                            d.Name = Txt(r.GetValue(1));
                            if (d.Id == null) { data.SkippedRows++; continue; }
                            data.Doors.Add(d);
                        }
                    }

                    using (OleDbCommand cmd = Command(con, lists ? ReadOnlyGuard.SqlCardsWithLists : ReadOnlyGuard.SqlCards))
                    using (OleDbDataReader r = cmd.ExecuteReader())
                    {
                        while (r.Read())
                        {
                            data.RowsRead++;
                            Card c = new Card();
                            if (!TryInt(r.GetValue(0), out c.No)) { data.SkippedRows++; continue; }
                            c.Type = Txt(r.GetValue(1));
                            c.DoorId = Txt(r.GetValue(2));
                            c.Begin = Dates.Parse(r.GetValue(3), ref data.BadDates);
                            c.End = Dates.Parse(r.GetValue(4), ref data.BadDates);
                            int st;
                            c.Status = TryInt(r.GetValue(5), out st) ? (int?)st : null;
                            c.IssuerId = Txt(r.GetValue(6));
                            c.Issued = Dates.Parse(r.GetValue(7), ref data.BadDates);
                            c.DisablerId = Txt(r.GetValue(8));
                            c.Disabled = Dates.Parse(r.GetValue(9), ref data.BadDates);
                            c.Computer = Txt(r.GetValue(10));
                            if (lists)
                            {
                                c.InnerDoors = Txt(r.GetValue(11));
                                c.CommonDoors = Txt(r.GetValue(12));
                            }

                            bool inWindow = (c.End.HasValue && c.End.Value >= windowStart)
                                || (c.Issued.HasValue && c.Issued.Value >= windowStart)
                                || (c.Disabled.HasValue && c.Disabled.Value >= windowStart);
                            if (inWindow) data.Cards.Add(c);
                        }
                    }
                }
            }
            finally
            {
                try { OleDbConnection.ReleaseObjectPool(); } catch { }
            }
            return data;
        }

        /// <summary>Up to 3 attempts (pauses 2 s and 4 s). Schema problems and guard violations are not retried.</summary>
        public static BtlockData ReadWithRetry(DbSettings s, DateTime nowLocal, WaitHandle stop)
        {
            int attempts = RetryPausesMs.Length + 1;
            for (int a = 1; ; a++)
            {
                try
                {
                    return ReadOnce(s, nowLocal);
                }
                catch (SchemaException) { throw; }
                catch (ReadOnlyViolationException) { throw; }
                catch (Exception ex)
                {
                    if (a >= attempts) throw new DatabaseException(Describe(ex));
                    int pause = RetryPausesMs[a - 1];
                    if (stop != null)
                    {
                        if (stop.WaitOne(pause)) throw new DatabaseException("Stopped while waiting to retry. Last problem: " + Describe(ex));
                    }
                    else
                    {
                        Thread.Sleep(pause);
                    }
                }
            }
        }

        // ---- messages --------------------------------------------------------------------------------------

        /// <summary>A short plain-English description of a database problem (always safe to log or send).</summary>
        public static string Describe(Exception ex)
        {
            if (ex is DatabaseException || ex is SchemaException) return Log.Short(ex.Message);
            string raw = Log.Short(ex);
            string m = raw.ToLowerInvariant();
            string hint = null;
            if (m.Contains("not a valid password")) hint = "The database password is wrong (or the database needs one).";
            else if (m.Contains("could not lock file"))
                hint = "The database file could not be locked: either another program has it open exclusively, or this program may not create its lock file (.ldb) in the database folder (the folder must allow writing for the account that runs this program).";
            else if (m.Contains("exclusively") || m.Contains("could not use") || m.Contains("already in use") || m.Contains("locked") || m.Contains("could not lock"))
                hint = "The database is locked by another program (BTLock may have it open exclusively).";
            else if (m.Contains("could not find file") || m.Contains("is not a valid path")) hint = "The database file was not found.";
            else if (m.Contains("not registered")) hint = "This PC has no Access database engine for this kind of file.";
            else if (m.Contains("unrecognized database format")) hint = "This file is not an Access database, or its format cannot be opened here.";
            else if (m.Contains("permission")) hint = "Windows does not allow this program to open the file.";
            if (hint == null) return raw;
            return Log.Short(hint + " (" + raw + ")");
        }

        // ---- "Test database" in the setup screen -------------------------------------------------------------

        public static DbTestResult Test(DbSettings s)
        {
            DbTestResult res = new DbTestResult();
            try
            {
                using (OleDbConnection con = Open(s))
                {
                    CheckColumns(con, ReadOnlyGuard.TableDoors, ReadOnlyGuard.SqlProbeDoors, ReadOnlyGuard.DoorColumns);
                    CheckColumns(con, ReadOnlyGuard.TableCards, ReadOnlyGuard.SqlProbeCards, ReadOnlyGuard.CardColumns);
                    res.Doors = Count(con, ReadOnlyGuard.SqlCountDoors);
                    res.Cards = Count(con, ReadOnlyGuard.SqlCountCards);
                }
                res.Ok = true;
                res.Message = "OK: " + res.Doors.ToString(CultureInfo.InvariantCulture) + " doors, "
                    + res.Cards.ToString(CultureInfo.InvariantCulture) + " cards on file.";
            }
            catch (Exception ex)
            {
                res.Ok = false;
                res.Message = Describe(ex);
            }
            finally
            {
                try { OleDbConnection.ReleaseObjectPool(); } catch { }
            }
            return res;
        }

        private static int Count(OleDbConnection con, string sql)
        {
            using (OleDbCommand cmd = Command(con, sql))
            {
                object o = cmd.ExecuteScalar();
                int n;
                return TryInt(o, out n) ? n : 0;
            }
        }
    }
}
