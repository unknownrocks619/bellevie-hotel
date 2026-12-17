using System;
using System.Collections.Generic;
using System.Text;
using System.Text.RegularExpressions;

namespace DoorCardsReader
{
    internal class ReadOnlyViolationException : Exception
    {
        public ReadOnlyViolationException(string message) : base(message) { }
    }

    /// <summary>
    /// The one gate every SQL statement must pass before it is executed (see BtlockReader.Command).
    ///
    /// The only statements that get through have exactly this shape:
    ///     SELECT col, col, ... FROM table            (columns from the allow-list of that table)
    ///     SELECT COUNT(*) FROM table
    ///     SELECT * FROM table WHERE 1=0              (schema probe: returns no rows at all)
    /// where table is "issuedcards" or "doors". Anything else throws and nothing runs: other verbs, a second statement,
    /// semicolons, comments, quotes, brackets, sub-queries, joins, other tables, other columns (holder_name, card_id ...).
    /// </summary>
    internal static class ReadOnlyGuard
    {
        public static readonly string[] CardColumns = new string[]
        {
            "card_no", "card_type", "door_id", "begin_time", "end_time", "card_status",
            "issuer_id", "issued_time", "disabler_id", "disabled_time", "computer_name"
        };

        /// <summary>
        /// The two lists of doors a card opens besides its own door (door ids, never a name). Optional: when this BTLock version has no such
        /// columns the reader works as before and the server simply cannot tell which cards open several doors.
        /// </summary>
        public static readonly string[] OptionalCardColumns = new string[] { "inner_doors", "common_doors" };

        public static readonly string[] DoorColumns = new string[] { "door_id", "door_name" };

        public const string TableCards = "issuedcards";
        public const string TableDoors = "doors";

        public static readonly string SqlCards =
            "SELECT card_no, card_type, door_id, begin_time, end_time, card_status, issuer_id, issued_time, disabler_id, disabled_time, computer_name FROM issuedcards";
        public static readonly string SqlCardsWithLists =
            "SELECT card_no, card_type, door_id, begin_time, end_time, card_status, issuer_id, issued_time, disabler_id, disabled_time, computer_name, inner_doors, common_doors FROM issuedcards";
        public static readonly string SqlDoors = "SELECT door_id, door_name FROM doors";
        public static readonly string SqlProbeCards = "SELECT * FROM issuedcards WHERE 1=0";
        public static readonly string SqlProbeDoors = "SELECT * FROM doors WHERE 1=0";
        public static readonly string SqlCountCards = "SELECT COUNT(*) FROM issuedcards";
        public static readonly string SqlCountDoors = "SELECT COUNT(*) FROM doors";

        private static readonly string[] Forbidden = new string[]
        {
            "INSERT", "UPDATE", "DELETE", "DROP", "ALTER", "CREATE", "EXEC", "EXECUTE", "INTO", "UNION", "TRUNCATE",
            "GRANT", "REVOKE", "MERGE", "ATTACH", "TRANSFORM", "PARAMETERS", "PROCEDURE", "JOIN", "IN", "WITH", "OWNERACCESS"
        };

        private static readonly Regex TokenRx = new Regex(@"[A-Za-z_][A-Za-z0-9_]*|[0-9]+|[,*()=]", RegexOptions.Compiled);

        /// <summary>Returns the statement unchanged when it is allowed, otherwise throws ReadOnlyViolationException.</summary>
        public static string Check(string sql)
        {
            if (sql == null) throw new ReadOnlyViolationException("Empty statement.");
            string s = sql.Trim();
            if (s.Length == 0) throw new ReadOnlyViolationException("Empty statement.");
            if (s.Length > 600) throw new ReadOnlyViolationException("Statement too long.");

            if (s.IndexOf(';') >= 0) throw new ReadOnlyViolationException("Semicolons are not allowed (one statement only).");
            if (s.IndexOf("--", StringComparison.Ordinal) >= 0 || s.IndexOf("/*", StringComparison.Ordinal) >= 0 || s.IndexOf("*/", StringComparison.Ordinal) >= 0 || s.IndexOf('#') >= 0)
                throw new ReadOnlyViolationException("Comments are not allowed.");
            foreach (char c in s)
            {
                bool ok = (c >= 'a' && c <= 'z') || (c >= 'A' && c <= 'Z') || (c >= '0' && c <= '9')
                    || c == '_' || c == ' ' || c == ',' || c == '*' || c == '(' || c == ')' || c == '=';
                if (!ok) throw new ReadOnlyViolationException("Character not allowed in a statement: code " + (int)c + ".");
            }

            List<string> t = new List<string>();
            foreach (Match m in TokenRx.Matches(s)) t.Add(m.Value.ToUpperInvariant());
            if (t.Count == 0 || t[0] != "SELECT") throw new ReadOnlyViolationException("Only SELECT statements are allowed.");

            for (int i = 1; i < t.Count; i++)
            {
                if (t[i] == "SELECT") throw new ReadOnlyViolationException("Sub-queries are not allowed.");
                if (Array.IndexOf(Forbidden, t[i]) >= 0) throw new ReadOnlyViolationException("Keyword not allowed: " + t[i] + ".");
            }

            // Grammar:  SELECT ( * | COUNT ( * ) | col {, col} ) FROM table [ WHERE 1 = 0 ]
            int p = 1;
            bool star = false, count = false;
            List<string> cols = new List<string>();
            if (p < t.Count && t[p] == "*")
            {
                star = true;
                p++;
            }
            else if (p + 3 < t.Count && t[p] == "COUNT" && t[p + 1] == "(" && t[p + 2] == "*" && t[p + 3] == ")")
            {
                count = true;
                p += 4;
            }
            else
            {
                while (true)
                {
                    if (p >= t.Count || !IsWord(t[p])) throw new ReadOnlyViolationException("Expected a column name.");
                    cols.Add(t[p]);
                    p++;
                    if (p < t.Count && t[p] == ",") { p++; continue; }
                    break;
                }
            }

            if (p >= t.Count || t[p] != "FROM") throw new ReadOnlyViolationException("Expected FROM.");
            p++;
            if (p >= t.Count || !IsWord(t[p])) throw new ReadOnlyViolationException("Expected a table name.");
            string table = t[p].ToLowerInvariant();
            p++;
            string[] allowed;
            if (table == TableCards) allowed = AllowedCardColumns();
            else if (table == TableDoors) allowed = DoorColumns;
            else throw new ReadOnlyViolationException("Table not allowed: " + table + ".");

            bool probe = false;
            if (p < t.Count)
            {
                if (p + 3 == t.Count - 1 && t[p] == "WHERE" && t[p + 1] == "1" && t[p + 2] == "=" && t[p + 3] == "0") probe = true;
                else throw new ReadOnlyViolationException("Unexpected text after the table name.");
            }

            if (star && !probe) throw new ReadOnlyViolationException("SELECT * is only allowed as the schema probe (WHERE 1=0).");
            if (probe && !star) throw new ReadOnlyViolationException("WHERE 1=0 is only allowed with SELECT *.");
            if (!star && !count)
            {
                foreach (string c in cols)
                {
                    bool found = false;
                    foreach (string a in allowed)
                    {
                        if (string.Equals(a, c, StringComparison.OrdinalIgnoreCase)) { found = true; break; }
                    }
                    if (!found) throw new ReadOnlyViolationException("Column not allowed: " + c.ToLowerInvariant() + ".");
                }
            }
            return sql;
        }

        private static string[] AllowedCardColumns()
        {
            string[] all = new string[CardColumns.Length + OptionalCardColumns.Length];
            CardColumns.CopyTo(all, 0);
            OptionalCardColumns.CopyTo(all, CardColumns.Length);
            return all;
        }

        private static bool IsWord(string token)
        {
            return token.Length > 0 && (char.IsLetter(token[0]) || token[0] == '_');
        }
    }
}
