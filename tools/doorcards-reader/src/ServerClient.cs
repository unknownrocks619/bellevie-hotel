using System;
using System.Collections.Generic;
using System.Globalization;
using System.IO;
using System.Net;
using System.Text;

namespace DoorCardsReader
{
    internal enum Outcome
    {
        Ok,
        BadToken,       // 401
        SwitchedOff,    // 403
        NotStarted,     // 409: the server has not had "Start integration" pressed for this reader
        BadPayload,    // 422: a bug, do not retry the same payload
        ServerError,    // any other HTTP status
        Unreachable     // no answer: DNS, connection refused, timeout, TLS problem ...
    }

    internal class HttpResult
    {
        public Outcome Outcome;
        public int Status;
        public string Body = "";
        public string Message = "";    // short, plain English, safe to log
        public int BytesSent;
        public bool Ok { get { return Outcome == Outcome.Ok; } }
    }

    internal class PingResult
    {
        public bool Ok;
        public Outcome Outcome;
        public string Message = "";
        public string Name = "";
        public string HotelTimezone = "";
        public string ServerTimeUtc = "";
        public int IntervalSeconds = App.DefaultIntervalSeconds;
        public bool Started = true;    // false while "Start integration" has not been pressed on the server (older servers do not say: true)
    }

    /// <summary>
    /// Talks to the hotel server (see CONTRACT.md). HTTPS only, except for localhost. TLS 1.2. Certificates are always validated
    /// (there is no validation callback anywhere in this program). The token only ever travels in the Authorization header.
    /// </summary>
    internal static class ServerClient
    {
        public const string PingPath = "/api/door-cards/ping";
        public const string SnapshotPath = "/api/door-cards/snapshot";

        /// <summary>Request timeout; 15 seconds (tests shorten it).</summary>
        public static int TimeoutMs = 15000;

        static ServerClient()
        {
            // TLS 1.2 explicitly (value 3072). No SSL3, no old TLS.
            ServicePointManager.SecurityProtocol = (SecurityProtocolType)3072;
            ServicePointManager.Expect100Continue = false;
        }

        /// <summary>Only the name "localhost", 127.0.0.1 and ::1 count as "this PC" (Uri writes IPv6 addresses in their long form).</summary>
        private static bool IsLocalHost(Uri uri)
        {
            if (string.Equals(uri.Host, "localhost", StringComparison.OrdinalIgnoreCase)) return true;
            IPAddress ip;
            if (IPAddress.TryParse(uri.DnsSafeHost, out ip)) return ip.Equals(IPAddress.Loopback) || ip.Equals(IPAddress.IPv6Loopback);
            return false;
        }

        /// <summary>
        /// Checks the server address typed by the manager. Returns the cleaned address (no trailing slash), or null with an error text.
        /// https is required; plain http is only accepted for localhost, 127.0.0.1 and ::1 (used by tests).
        /// </summary>
        public static string NormalizeBase(string url, out string error)
        {
            error = null;
            string u = (url ?? "").Trim();
            if (u.Length == 0)
            {
                error = "Please type the server address (it starts with https://).";
                return null;
            }
            Uri uri;
            if (!Uri.TryCreate(u, UriKind.Absolute, out uri) || string.IsNullOrEmpty(uri.Host))
            {
                error = "The server address is not valid. It should look like https://example.com";
                return null;
            }
            if (!string.IsNullOrEmpty(uri.UserInfo))
            {
                error = "The server address must not contain a user name or password.";
                return null;
            }
            if (uri.Scheme == Uri.UriSchemeHttps)
            {
                // fine
            }
            else if (uri.Scheme == Uri.UriSchemeHttp && IsLocalHost(uri))
            {
                // allowed only for a program running on this same PC
            }
            else
            {
                error = "The server address must start with https:// (a plain http:// address is refused, so the token is never sent unprotected).";
                return null;
            }
            if (!string.IsNullOrEmpty(uri.Query) || !string.IsNullOrEmpty(uri.Fragment))
            {
                error = "The server address must not contain a ? or # part.";
                return null;
            }
            string clean = uri.GetLeftPart(UriPartial.Path).TrimEnd('/');
            return clean;
        }

        public static HttpResult Get(string baseUrl, string token, string path)
        {
            return Send("GET", baseUrl, token, path, null);
        }

        public static HttpResult Post(string baseUrl, string token, string path, string json)
        {
            return Send("POST", baseUrl, token, path, json);
        }

        private static HttpResult Send(string method, string baseUrl, string token, string path, string json)
        {
            HttpResult res = new HttpResult();
            string err;
            string clean = NormalizeBase(baseUrl, out err);
            if (clean == null)
            {
                res.Outcome = Outcome.Unreachable;
                res.Message = err;
                return res;
            }
            if (string.IsNullOrEmpty(token))
            {
                res.Outcome = Outcome.BadToken;
                res.Message = "No device token is set.";
                return res;
            }
            HttpWebResponse resp = null;
            try
            {
                HttpWebRequest req = (HttpWebRequest)WebRequest.Create(clean + path);
                req.Method = method;
                req.Timeout = TimeoutMs;
                req.ReadWriteTimeout = TimeoutMs;
                req.KeepAlive = false;
                req.AllowAutoRedirect = false;      // never let a redirect carry the token somewhere else
                req.UserAgent = "DoorCardsReader/" + App.Version;
                req.Accept = "application/json";
                req.Headers.Add("Authorization", "Bearer " + token);
                if (req.RequestUri.IsLoopback) req.Proxy = null;
                if (json != null)
                {
                    byte[] body = Encoding.UTF8.GetBytes(json);
                    req.ContentType = "application/json";
                    req.ContentLength = body.Length;
                    res.BytesSent = body.Length;
                    using (Stream s = req.GetRequestStream()) s.Write(body, 0, body.Length);
                }
                resp = (HttpWebResponse)req.GetResponse();
            }
            catch (WebException ex)
            {
                if (ex.Response != null)
                {
                    resp = (HttpWebResponse)ex.Response;
                }
                else
                {
                    res.Outcome = Outcome.Unreachable;
                    res.Message = Describe(ex);
                    return res;
                }
            }
            catch (Exception ex)
            {
                res.Outcome = Outcome.Unreachable;
                res.Message = Log.Short(ex);
                return res;
            }

            using (resp)
            {
                res.Status = (int)resp.StatusCode;
                try
                {
                    using (Stream s = resp.GetResponseStream())
                    using (StreamReader sr = new StreamReader(s, Encoding.UTF8))
                    {
                        char[] buf = new char[8192];
                        StringBuilder sb = new StringBuilder();
                        int n;
                        while (sb.Length < 65536 && (n = sr.Read(buf, 0, buf.Length)) > 0) sb.Append(buf, 0, n);
                        res.Body = sb.ToString();
                    }
                }
                catch (Exception)
                {
                    res.Body = "";
                }
            }

            int st = res.Status;
            if (st >= 200 && st < 300)
            {
                res.Outcome = Outcome.Ok;
                res.Message = "HTTP " + st;
            }
            else if (st == 401)
            {
                res.Outcome = Outcome.BadToken;
                res.Message = "The server refused the token (HTTP 401).";
            }
            else if (st == 403)
            {
                res.Outcome = Outcome.SwitchedOff;
                res.Message = "Door cards are switched off on this server (HTTP 403).";
            }
            else if (st == 409)
            {
                res.Outcome = Outcome.NotStarted;
                res.Message = "The server has not started the integration for this reader yet (HTTP 409). On the hotel system press Door cards > Set up > Start integration.";
            }
            else if (st == 422)
            {
                res.Outcome = Outcome.BadPayload;
                res.Message = "The server rejected the data (HTTP 422): " + ServerMessage(res.Body);
            }
            else if (st >= 300 && st < 400)
            {
                res.Outcome = Outcome.ServerError;
                res.Message = "The server redirected the request (HTTP " + st + "). Check the server address.";
            }
            else
            {
                res.Outcome = Outcome.ServerError;
                res.Message = "The server answered with an error (HTTP " + st + ").";
            }
            return res;
        }

        private static string ServerMessage(string body)
        {
            try
            {
                Dictionary<string, object> d = Json.Parse(body) as Dictionary<string, object>;
                if (d != null)
                {
                    object m;
                    if (d.TryGetValue("message", out m) && m != null) return Log.Short(Convert.ToString(m, CultureInfo.InvariantCulture));
                    if (d.TryGetValue("error", out m) && m != null) return Log.Short(Convert.ToString(m, CultureInfo.InvariantCulture));
                }
            }
            catch (Exception) { }
            return "no details";
        }

        private static string Describe(WebException ex)
        {
            switch (ex.Status)
            {
                case WebExceptionStatus.Timeout: return "The server did not answer in time.";
                case WebExceptionStatus.NameResolutionFailure: return "The server name could not be found (check the address and the internet connection).";
                case WebExceptionStatus.ConnectFailure: return "Could not connect to the server (check the address and the internet connection).";
                case WebExceptionStatus.TrustFailure:
                case WebExceptionStatus.SecureChannelFailure: return "The secure connection to the server failed (certificate or TLS problem). " + Log.Short(ex.Message);
                case WebExceptionStatus.ProxyNameResolutionFailure: return "The proxy server could not be found.";
                default: return Log.Short(ex.Message);
            }
        }

        // ---- ping ------------------------------------------------------------------------------------------

        public static int ClampInterval(int seconds)
        {
            if (seconds < 30) return 30;
            if (seconds > 300) return 300;
            return seconds;
        }

        public static PingResult Ping(string baseUrl, string token)
        {
            PingResult p = new PingResult();
            HttpResult r = Get(baseUrl, token, PingPath);
            p.Outcome = r.Outcome;
            switch (r.Outcome)
            {
                case Outcome.Ok:
                    {
                        Dictionary<string, object> d = null;
                        try { d = Json.Parse(r.Body) as Dictionary<string, object>; } catch (Exception) { }
                        if (d == null)
                        {
                            p.Outcome = Outcome.ServerError;
                            p.Message = "The server answered, but not with the expected reply. Is this the right address?";
                            return p;
                        }
                        p.Ok = true;
                        p.Name = Field(d, "name");
                        p.HotelTimezone = Field(d, "hotel_timezone");
                        p.ServerTimeUtc = Field(d, "server_time_utc");
                        int iv;
                        string ivs = Field(d, "interval_seconds");
                        if (ivs.Length > 0 && int.TryParse(ivs.Split('.')[0], NumberStyles.Integer, CultureInfo.InvariantCulture, out iv)) p.IntervalSeconds = ClampInterval(iv);
                        else p.IntervalSeconds = App.DefaultIntervalSeconds;
                        string started = Field(d, "started");
                        p.Started = started.Length == 0 || String.Equals(started, "true", StringComparison.OrdinalIgnoreCase);
                        p.Message = "OK: connected to \"" + p.Name + "\"" + (p.HotelTimezone.Length > 0 ? ", hotel time zone " + p.HotelTimezone : "")
                            + ". The server asks for a check every " + p.IntervalSeconds + " seconds."
                            + (p.Started ? "" : " Note: Start integration has not been pressed for this reader on the server yet, so it will not accept any data until it is.");
                        return p;
                    }
                case Outcome.BadToken:
                    p.Message = "The server refused the token (it is wrong or has been revoked). Make a new token on the server: Daily Sheet > Door cards > Set up > Make reader and token.";
                    return p;
                case Outcome.SwitchedOff:
                    p.Message = "The server answered, but door cards are switched off there (this looks like a test copy of the hotel system).";
                    return p;
                case Outcome.Unreachable:
                    p.Message = "Could not reach the server: " + r.Message;
                    return p;
                default:
                    p.Message = r.Message;
                    return p;
            }
        }

        private static string Field(Dictionary<string, object> d, string key)
        {
            object v;
            if (d.TryGetValue(key, out v) && v != null) return Convert.ToString(v, CultureInfo.InvariantCulture);
            return "";
        }
    }
}
