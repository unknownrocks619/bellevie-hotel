using System;
using System.Collections.Generic;
using System.Globalization;
using System.Security.Cryptography;
using System.Text;
using System.Web.Script.Serialization;

namespace DoorCardsReader
{
    // ---- data read from BTLock ---------------------------------------------------------------------------

    internal class Door
    {
        public string Id;
        public string Name;
    }

    internal class Card
    {
        public int No;
        public string Type;
        public string DoorId;
        public DateTime? Begin;
        public DateTime? End;
        public int? Status;
        public string IssuerId;
        public DateTime? Issued;
        public string DisablerId;
        public DateTime? Disabled;
        public string Computer;
        public string InnerDoors;    // door ids this card also opens (BTLock's own text, at most 60 characters); null when none or the column does not exist
        public string CommonDoors;
    }

    internal class BtlockData
    {
        public List<Door> Doors = new List<Door>();
        public List<Card> Cards = new List<Card>();   // only the cards inside the window
        public int RowsRead;                           // all rows of issuedcards, before the window filter
        public int SkippedRows;                        // rows that could not be used (no card number, no door id)
        public int BadDates;                           // date values that could not be understood
    }

    // ---- dates ---------------------------------------------------------------------------------------------

    internal static class Dates
    {
        private static readonly string[] Formats = new string[]
        {
            "yyyy-MM-dd HH:mm:ss", "yyyy-MM-dd HH:mm", "yyyy-MM-ddTHH:mm:ss", "yyyy-MM-ddTHH:mm",
            "dd/MM/yyyy HH:mm:ss", "dd/MM/yyyy HH:mm", "dd/MM/yyyy", "yyyy-MM-dd", "yyyy/MM/dd HH:mm:ss", "yyyy/MM/dd"
        };

        public static string Format(DateTime? d)
        {
            if (!d.HasValue) return null;
            return d.Value.ToString("yyyy-MM-ddTHH:mm:ss", CultureInfo.InvariantCulture);
        }

        public static string FormatUtc(DateTime utc)
        {
            return utc.ToString("yyyy-MM-ddTHH:mm:ss", CultureInfo.InvariantCulture) + "Z";
        }

        /// <summary>
        /// Access gives a DateTime; if a column comes back as text it is parsed with the invariant culture.
        /// Empty/NULL gives null; text that cannot be understood gives null and raises the bad counter (the value itself is never logged).
        /// </summary>
        public static DateTime? Parse(object value, ref int bad)
        {
            if (value == null || value is DBNull) return null;
            if (value is DateTime) return (DateTime)value;
            string s = Convert.ToString(value, CultureInfo.InvariantCulture);
            if (s == null) return null;
            s = s.Trim();
            if (s.Length == 0) return null;
            DateTime d;
            if (DateTime.TryParseExact(s, Formats, CultureInfo.InvariantCulture, DateTimeStyles.None, out d)) return d;
            bad++;
            return null;
        }
    }

    // ---- JSON ----------------------------------------------------------------------------------------------

    internal static class Json
    {
        /// <summary>A JSON string literal. Everything outside printable ASCII is written as \uXXXX, so the output is pure ASCII.</summary>
        public static string Quote(string s)
        {
            if (s == null) return "null";
            StringBuilder sb = new StringBuilder(s.Length + 2);
            sb.Append('"');
            foreach (char c in s)
            {
                switch (c)
                {
                    case '"': sb.Append("\\\""); break;
                    case '\\': sb.Append("\\\\"); break;
                    case '\n': sb.Append("\\n"); break;
                    case '\r': sb.Append("\\r"); break;
                    case '\t': sb.Append("\\t"); break;
                    case '\b': sb.Append("\\b"); break;
                    case '\f': sb.Append("\\f"); break;
                    default:
                        if (c < 0x20 || c > 0x7E) sb.Append("\\u").Append(((int)c).ToString("x4", CultureInfo.InvariantCulture));
                        else sb.Append(c);
                        break;
                }
            }
            sb.Append('"');
            return sb.ToString();
        }

        public static string Str(string s) { return Quote(s); }

        public static string Num(int? n)
        {
            return n.HasValue ? n.Value.ToString(CultureInfo.InvariantCulture) : "null";
        }

        public static object Parse(string text)
        {
            JavaScriptSerializer js = new JavaScriptSerializer();
            js.MaxJsonLength = int.MaxValue;
            return js.DeserializeObject(text);
        }

        /// <summary>Re-indents compact JSON for people to read (the content is unchanged).</summary>
        public static string Pretty(string compact)
        {
            StringBuilder sb = new StringBuilder(compact.Length * 2);
            int depth = 0;
            bool inString = false;
            for (int i = 0; i < compact.Length; i++)
            {
                char c = compact[i];
                if (inString)
                {
                    sb.Append(c);
                    if (c == '\\' && i + 1 < compact.Length) { sb.Append(compact[++i]); }
                    else if (c == '"') inString = false;
                    continue;
                }
                switch (c)
                {
                    case '"': inString = true; sb.Append(c); break;
                    case '{':
                    case '[':
                        if (i + 1 < compact.Length && (compact[i + 1] == '}' || compact[i + 1] == ']'))
                        {
                            sb.Append(c).Append(compact[i + 1]);
                            i++;
                        }
                        else
                        {
                            depth++;
                            sb.Append(c).Append("\r\n").Append(' ', depth * 2);
                        }
                        break;
                    case '}':
                    case ']':
                        depth--;
                        sb.Append("\r\n").Append(' ', depth * 2).Append(c);
                        break;
                    case ',': sb.Append(",\r\n").Append(' ', depth * 2); break;
                    case ':': sb.Append(": "); break;
                    default: sb.Append(c); break;
                }
            }
            return sb.ToString();
        }
    }

    // ---- payload builder -----------------------------------------------------------------------------------

    internal static class Payload
    {
        private static void Head(StringBuilder sb, string state, bool heartbeat, string error, DateTime sentUtc)
        {
            sb.Append("{\"agent_version\":").Append(Json.Quote(App.Version));
            sb.Append(",\"computer\":").Append(Json.Quote(Environment.MachineName));
            sb.Append(",\"sent_at_utc\":").Append(Json.Quote(Dates.FormatUtc(sentUtc)));
            sb.Append(",\"state\":").Append(Json.Quote(state));
            sb.Append(",\"heartbeat\":").Append(heartbeat ? "true" : "false");
            sb.Append(",\"error\":").Append(Json.Quote(error));
            sb.Append(",\"engine\":\"access\",\"window_days\":").Append(App.WindowDays.ToString(CultureInfo.InvariantCulture));
        }

        /// <summary>A normal snapshot (part/parts are only written when the cards are split over several requests).</summary>
        public static string Snapshot(DateTime sentUtc, List<Door> doors, List<Card> cards, int part, int parts)
        {
            StringBuilder sb = new StringBuilder();
            Head(sb, "ok", false, null, sentUtc);
            if (parts > 1)
            {
                sb.Append(",\"part\":").Append(part.ToString(CultureInfo.InvariantCulture));
                sb.Append(",\"parts\":").Append(parts.ToString(CultureInfo.InvariantCulture));
            }
            sb.Append(",\"doors\":");
            AppendDoors(sb, doors);
            sb.Append(",\"cards\":");
            AppendCards(sb, cards);
            sb.Append('}');
            return sb.ToString();
        }

        /// <summary>"Nothing changed, still alive": no doors, no cards.</summary>
        public static string Heartbeat(DateTime sentUtc)
        {
            StringBuilder sb = new StringBuilder();
            Head(sb, "ok", true, null, sentUtc);
            sb.Append('}');
            return sb.ToString();
        }

        /// <summary>"I cannot read BTLock": state error with a short text, no cards.</summary>
        public static string ErrorReport(DateTime sentUtc, string error)
        {
            StringBuilder sb = new StringBuilder();
            Head(sb, "error", false, Log.Short(error), sentUtc);
            sb.Append('}');
            return sb.ToString();
        }

        public static void AppendDoors(StringBuilder sb, List<Door> doors)
        {
            sb.Append('[');
            for (int i = 0; i < doors.Count; i++)
            {
                if (i > 0) sb.Append(',');
                sb.Append("{\"door_id\":").Append(Json.Quote(doors[i].Id));
                sb.Append(",\"door_name\":").Append(Json.Quote(doors[i].Name)).Append('}');
            }
            sb.Append(']');
        }

        public static void AppendCards(StringBuilder sb, List<Card> cards)
        {
            sb.Append('[');
            for (int i = 0; i < cards.Count; i++)
            {
                Card c = cards[i];
                if (i > 0) sb.Append(',');
                sb.Append("{\"card_no\":").Append(c.No.ToString(CultureInfo.InvariantCulture));
                sb.Append(",\"card_type\":").Append(Json.Quote(c.Type));
                sb.Append(",\"door_id\":").Append(Json.Quote(c.DoorId));
                sb.Append(",\"begin_time\":").Append(Json.Quote(Dates.Format(c.Begin)));
                sb.Append(",\"end_time\":").Append(Json.Quote(Dates.Format(c.End)));
                sb.Append(",\"card_status\":").Append(Json.Num(c.Status));
                sb.Append(",\"issuer_id\":").Append(Json.Quote(c.IssuerId));
                sb.Append(",\"issued_time\":").Append(Json.Quote(Dates.Format(c.Issued)));
                sb.Append(",\"disabler_id\":").Append(Json.Quote(c.DisablerId));
                sb.Append(",\"disabled_time\":").Append(Json.Quote(Dates.Format(c.Disabled)));
                sb.Append(",\"computer_name\":").Append(Json.Quote(c.Computer));
                sb.Append(",\"inner_doors\":").Append(Json.Quote(c.InnerDoors));
                sb.Append(",\"common_doors\":").Append(Json.Quote(c.CommonDoors));
                sb.Append('}');
            }
            sb.Append(']');
        }

        public static List<Door> SortedDoors(List<Door> doors)
        {
            List<Door> d = new List<Door>(doors);
            d.Sort(delegate(Door a, Door b)
            {
                int r = string.CompareOrdinal(a.Id ?? "", b.Id ?? "");
                if (r != 0) return r;
                return string.CompareOrdinal(a.Name ?? "", b.Name ?? "");
            });
            return d;
        }

        public static List<Card> SortedCards(List<Card> cards)
        {
            List<Card> c = new List<Card>(cards);
            c.Sort(delegate(Card a, Card b)
            {
                int r = a.No.CompareTo(b.No);
                if (r != 0) return r;
                r = string.CompareOrdinal(a.DoorId ?? "", b.DoorId ?? "");
                if (r != 0) return r;
                return string.CompareOrdinal(Dates.Format(a.Issued) ?? "", Dates.Format(b.Issued) ?? "");
            });
            return c;
        }

        /// <summary>SHA-1 (hex) of the canonical JSON of doors + cards, sorted, without anything time-dependent (no sent_at_utc).</summary>
        public static string Fingerprint(List<Door> doors, List<Card> cards)
        {
            StringBuilder sb = new StringBuilder();
            sb.Append("{\"doors\":");
            AppendDoors(sb, SortedDoors(doors));
            sb.Append(",\"cards\":");
            AppendCards(sb, SortedCards(cards));
            sb.Append('}');
            using (SHA1 sha = SHA1.Create())
            {
                byte[] h = sha.ComputeHash(Encoding.ASCII.GetBytes(sb.ToString()));
                StringBuilder hex = new StringBuilder();
                foreach (byte b in h) hex.Append(b.ToString("x2", CultureInfo.InvariantCulture));
                return hex.ToString();
            }
        }

        /// <summary>Splits the (sorted) cards into requests of at most App.MaxCardsPerRequest.</summary>
        public static List<List<Card>> Split(List<Card> sortedCards)
        {
            List<List<Card>> parts = new List<List<Card>>();
            int i = 0;
            do
            {
                int n = Math.Min(App.MaxCardsPerRequest, sortedCards.Count - i);
                parts.Add(sortedCards.GetRange(i, n));
                i += n;
            } while (i < sortedCards.Count);
            return parts;
        }
    }
}
