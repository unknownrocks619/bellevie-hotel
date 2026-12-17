using System;
using System.Collections.Generic;
using System.Drawing;
using System.IO;
using System.Threading;
using System.Windows.Forms;

namespace DoorCardsReader
{
    /// <summary>The setup screen for the hotel manager. Plain, every control labelled in plain English.</summary>
    internal class SetupForm : Form
    {
        private AppConfig saved;
        private bool hasSaved;
        private string savedProblem;

        private Label lblFolder, lblExisting, lblServerResult, lblDbResult, lblSaveHint, lblTokenHint, lblPasswordHint;
        private TextBox tbServer, tbToken, tbDbPath, tbDbPassword;
        private RadioButton rbAccess, rbSql;
        private CheckBox chkNoPassword;
        private Button btnTestServer, btnBrowse, btnTestDb, btnSave, btnSaveInstall, btnCancel;

        private bool serverOk, dbOk, busy;

        /// <summary>Set by --selftest so that message boxes do not block it; the text is kept in LastMessage.</summary>
        public static bool SilentForTests;
        public static string LastMessage = "";

        private void Notify(string text, string caption, MessageBoxIcon icon)
        {
            LastMessage = text;
            if (SilentForTests) return;
            MessageBox.Show(this, text, caption, MessageBoxButtons.OK, icon);
        }

        public SetupForm()
        {
            LoadSaved();
            BuildUi();
            UpdateButtons();
        }

        private void LoadSaved()
        {
            hasSaved = false;
            saved = null;
            savedProblem = null;
            if (!ConfigStore.Exists()) return;
            try
            {
                saved = ConfigStore.Load();
                hasSaved = true;
            }
            catch (ConfigException ex)
            {
                savedProblem = ex.Message;
            }
        }

        // ---- layout ----------------------------------------------------------------------------------------

        private static Label MakeLabel(string text, int x, int y, int w, int h)
        {
            Label l = new Label();
            l.Text = text;
            l.Location = new Point(x, y);
            l.Size = new Size(w, h);
            return l;
        }

        private void BuildUi()
        {
            SuspendLayout();
            Text = "Door Cards Reader - setup";
            Font = new Font("Segoe UI", 9F);
            FormBorderStyle = FormBorderStyle.FixedDialog;
            MaximizeBox = false;
            MinimizeBox = false;
            StartPosition = FormStartPosition.CenterScreen;

            Label title = MakeLabel("Door Cards Reader", 16, 12, 600, 28);
            title.Font = new Font("Segoe UI", 14F, FontStyle.Bold);
            Controls.Add(title);

            Label safe = MakeLabel("This program only reads BTLock. It never changes it.", 16, 44, 600, 20);
            safe.ForeColor = Color.DarkGreen;
            safe.Font = new Font("Segoe UI", 9F, FontStyle.Bold);
            Controls.Add(safe);

            lblFolder = MakeLabel("Settings folder: " + ConfigStore.Dir, 16, 68, 608, 20);
            Controls.Add(lblFolder);

            string existing;
            if (hasSaved) existing = "A saved setup exists. The saved token and password are never shown here.";
            else if (savedProblem != null) existing = "A saved setup exists but cannot be used: " + savedProblem;
            else existing = "No setup has been saved yet.";
            lblExisting = MakeLabel(existing, 16, 88, 608, 34);
            Controls.Add(lblExisting);

            // ---- 1. server ----
            GroupBox gbServer = new GroupBox();
            gbServer.Text = "1. Hotel server";
            gbServer.Location = new Point(16, 126);
            gbServer.Size = new Size(608, 158);
            Controls.Add(gbServer);

            gbServer.Controls.Add(MakeLabel("Server address:", 14, 30, 140, 20));
            tbServer = new TextBox();
            tbServer.Location = new Point(160, 27);
            tbServer.Size = new Size(430, 23);
            tbServer.Text = hasSaved ? saved.ServerUrl : "";
            tbServer.TextChanged += delegate { serverOk = false; UpdateButtons(); };
            gbServer.Controls.Add(tbServer);
            Label hint1 = MakeLabel("Starts with https://  for example https://hotel.example.com", 160, 52, 430, 18);
            hint1.ForeColor = SystemColors.GrayText;
            gbServer.Controls.Add(hint1);

            gbServer.Controls.Add(MakeLabel("Device token:", 14, 80, 140, 20));
            tbToken = new TextBox();
            tbToken.Location = new Point(160, 77);
            tbToken.Size = new Size(430, 23);
            tbToken.UseSystemPasswordChar = true;
            tbToken.TextChanged += delegate { serverOk = false; UpdateButtons(); };
            gbServer.Controls.Add(tbToken);
            lblTokenHint = MakeLabel(hasSaved && saved.Token.Length > 0
                ? "A token is saved. Leave empty to keep the saved value."
                : "Made on the server: Door cards > Set up > Make reader and token.", 160, 102, 430, 18);
            lblTokenHint.ForeColor = SystemColors.GrayText;
            gbServer.Controls.Add(lblTokenHint);

            btnTestServer = new Button();
            btnTestServer.Text = "Test server";
            btnTestServer.Location = new Point(14, 122);
            btnTestServer.Size = new Size(120, 28);
            btnTestServer.Click += delegate { TestServer(); };
            gbServer.Controls.Add(btnTestServer);
            lblServerResult = MakeLabel("", 144, 118, 450, 36);
            gbServer.Controls.Add(lblServerResult);

            // ---- 2. database ----
            GroupBox gbDb = new GroupBox();
            gbDb.Text = "2. BTLock database";
            gbDb.Location = new Point(16, 294);
            gbDb.Size = new Size(608, 236);
            Controls.Add(gbDb);

            gbDb.Controls.Add(MakeLabel("Database type:", 14, 30, 140, 20));
            rbAccess = new RadioButton();
            rbAccess.Text = "Access file";
            rbAccess.Checked = true;
            rbAccess.Location = new Point(160, 28);
            rbAccess.Size = new Size(110, 22);
            gbDb.Controls.Add(rbAccess);
            rbSql = new RadioButton();
            rbSql.Text = "SQL Server (not built yet)";
            rbSql.Enabled = false;
            rbSql.Location = new Point(280, 28);
            rbSql.Size = new Size(260, 22);
            gbDb.Controls.Add(rbSql);

            gbDb.Controls.Add(MakeLabel("Access file:", 14, 62, 140, 20));
            tbDbPath = new TextBox();
            tbDbPath.Location = new Point(160, 59);
            tbDbPath.Size = new Size(336, 23);
            tbDbPath.Text = hasSaved ? saved.DbPath : "";
            tbDbPath.TextChanged += delegate { dbOk = false; UpdateButtons(); };
            gbDb.Controls.Add(tbDbPath);
            btnBrowse = new Button();
            btnBrowse.Text = "Browse...";
            btnBrowse.Location = new Point(504, 57);
            btnBrowse.Size = new Size(86, 27);
            btnBrowse.Click += delegate { Browse(); };
            gbDb.Controls.Add(btnBrowse);
            Label hint2 = MakeLabel("BTLock's data file (ends with .mdb). It is opened read-only.", 160, 85, 430, 18);
            hint2.ForeColor = SystemColors.GrayText;
            gbDb.Controls.Add(hint2);

            gbDb.Controls.Add(MakeLabel("Database password (optional):", 14, 112, 140, 34));
            tbDbPassword = new TextBox();
            tbDbPassword.Location = new Point(160, 109);
            tbDbPassword.Size = new Size(430, 23);
            tbDbPassword.UseSystemPasswordChar = true;
            tbDbPassword.TextChanged += delegate { dbOk = false; UpdateButtons(); };
            gbDb.Controls.Add(tbDbPassword);
            bool savedPw = hasSaved && saved.DbPassword.Length > 0;
            lblPasswordHint = MakeLabel(savedPw
                ? "A password is saved. Leave empty to keep the saved value."
                : "Leave empty if the database has no password.", 160, 134, 430, 18);
            lblPasswordHint.ForeColor = SystemColors.GrayText;
            gbDb.Controls.Add(lblPasswordHint);
            chkNoPassword = new CheckBox();
            chkNoPassword.Text = "This database has no password (remove the saved one)";
            chkNoPassword.Location = new Point(160, 154);
            chkNoPassword.Size = new Size(430, 22);
            chkNoPassword.Visible = savedPw;
            chkNoPassword.CheckedChanged += delegate { dbOk = false; UpdateButtons(); };
            gbDb.Controls.Add(chkNoPassword);

            btnTestDb = new Button();
            btnTestDb.Text = "Test database";
            btnTestDb.Location = new Point(14, 186);
            btnTestDb.Size = new Size(120, 28);
            btnTestDb.Click += delegate { TestDatabase(); };
            gbDb.Controls.Add(btnTestDb);
            lblDbResult = MakeLabel("", 144, 182, 450, 46);
            gbDb.Controls.Add(lblDbResult);

            // ---- bottom ----
            lblSaveHint = MakeLabel("", 16, 540, 608, 20);
            lblSaveHint.ForeColor = SystemColors.GrayText;
            Controls.Add(lblSaveHint);

            btnSave = new Button();
            btnSave.Text = "Save";
            btnSave.Location = new Point(16, 568);
            btnSave.Size = new Size(100, 30);
            btnSave.Click += delegate { Save(false); };
            Controls.Add(btnSave);

            btnSaveInstall = new Button();
            btnSaveInstall.Text = "Save and install service";
            btnSaveInstall.Location = new Point(126, 568);
            btnSaveInstall.Size = new Size(190, 30);
            btnSaveInstall.Click += delegate { Save(true); };
            Controls.Add(btnSaveInstall);

            btnCancel = new Button();
            btnCancel.Text = "Cancel";
            btnCancel.Location = new Point(524, 568);
            btnCancel.Size = new Size(100, 30);
            btnCancel.Click += delegate { Close(); };
            Controls.Add(btnCancel);
            CancelButton = btnCancel;

            AutoScaleDimensions = new SizeF(96F, 96F);
            AutoScaleMode = AutoScaleMode.Dpi;
            ClientSize = new Size(640, 614);
            ResumeLayout(false);
        }

        // ---- state -----------------------------------------------------------------------------------------

        private string EffectiveToken()
        {
            if (tbToken.Text.Length > 0) return tbToken.Text;
            return hasSaved ? saved.Token : "";
        }

        private string EffectivePassword()
        {
            if (chkNoPassword.Visible && chkNoPassword.Checked) return "";
            if (tbDbPassword.Text.Length > 0) return tbDbPassword.Text;
            return hasSaved ? saved.DbPassword : "";
        }

        private void UpdateButtons()
        {
            btnTestServer.Enabled = !busy;
            btnTestDb.Enabled = !busy;
            btnBrowse.Enabled = !busy;
            bool both = serverOk && dbOk && !busy;
            btnSave.Enabled = both;
            btnSaveInstall.Enabled = both;
            if (serverOk && dbOk) lblSaveHint.Text = "Both tests passed. You can save now.";
            else if (serverOk) lblSaveHint.Text = "The Save buttons unlock after you have tested the database too.";
            else if (dbOk) lblSaveHint.Text = "The Save buttons unlock after you have tested the server too.";
            else lblSaveHint.Text = "The Save buttons unlock after both tests have passed.";
        }

        private static void ShowResult(Label l, bool ok, string text)
        {
            l.ForeColor = ok ? Color.DarkGreen : Color.Firebrick;
            l.Text = text;
        }

        private void Run(Action work, Action done)
        {
            busy = true;
            UpdateButtons();
            Thread t = new Thread(delegate()
            {
                try { work(); }
                catch (Exception ex) { Log.Error("Setup screen: " + Log.Short(ex)); }
                try
                {
                    if (!IsDisposed) BeginInvoke(new Action(delegate { busy = false; done(); UpdateButtons(); }));
                }
                catch (Exception) { }
            });
            t.IsBackground = true;
            t.Start();
        }

        // ---- actions ---------------------------------------------------------------------------------------

        private void Browse()
        {
            using (OpenFileDialog dlg = new OpenFileDialog())
            {
                dlg.Title = "Choose BTLock's database file";
                dlg.Filter = "Access database (*.mdb;*.accdb)|*.mdb;*.accdb|All files (*.*)|*.*";
                dlg.CheckFileExists = true;
                try
                {
                    if (tbDbPath.Text.Length > 0 && Directory.Exists(Path.GetDirectoryName(tbDbPath.Text))) dlg.InitialDirectory = Path.GetDirectoryName(tbDbPath.Text);
                }
                catch (Exception) { }
                if (dlg.ShowDialog(this) == DialogResult.OK) tbDbPath.Text = dlg.FileName;
            }
        }

        private void TestServer()
        {
            string url = tbServer.Text;
            string token = EffectiveToken();
            serverOk = false;
            ShowResult(lblServerResult, true, "Testing...");
            PingResult result = null;
            Run(delegate
            {
                string err;
                string clean = ServerClient.NormalizeBase(url, out err);
                if (clean == null)
                {
                    result = new PingResult();
                    result.Message = err;
                }
                else if (token.Length == 0)
                {
                    result = new PingResult();
                    result.Message = "Please type the device token.";
                }
                else
                {
                    result = ServerClient.Ping(clean, token);
                }
            }, delegate
            {
                serverOk = result != null && result.Ok;
                ShowResult(lblServerResult, serverOk, result == null ? "The test did not finish." : result.Message);
            });
        }

        private void TestDatabase()
        {
            DbSettings s = new DbSettings();
            s.Path = tbDbPath.Text.Trim();
            s.Password = EffectivePassword();
            dbOk = false;
            ShowResult(lblDbResult, true, "Testing...");
            DbTestResult result = null;
            Run(delegate
            {
                if (s.Path.Length == 0)
                {
                    result = new DbTestResult();
                    result.Message = "Please choose BTLock's database file.";
                }
                else
                {
                    result = BtlockReader.Test(s);
                }
            }, delegate
            {
                dbOk = result != null && result.Ok;
                ShowResult(lblDbResult, dbOk, result == null ? "The test did not finish." : result.Message);
            });
        }

        private AppConfig Build()
        {
            AppConfig c = new AppConfig();
            string err;
            c.ServerUrl = ServerClient.NormalizeBase(tbServer.Text, out err) ?? tbServer.Text.Trim();
            c.Token = EffectiveToken();
            c.DbType = "access";
            c.DbPath = tbDbPath.Text.Trim();
            c.DbPassword = EffectivePassword();
            return c;
        }

        private void Save(bool install)
        {
            AppConfig c = Build();
            try
            {
                ConfigStore.Save(c);
            }
            catch (UnauthorizedAccessException)
            {
                Notify("Windows did not allow saving into " + ConfigStore.Dir + ".\r\n\r\nClose this window and start the program again with \"Run as administrator\".",
                    "Cannot save", MessageBoxIcon.Warning);
                return;
            }
            catch (Exception ex)
            {
                Notify("The settings could not be saved: " + Log.Short(ex), "Cannot save", MessageBoxIcon.Warning);
                return;
            }
            saved = c;
            hasSaved = true;
            tbToken.Text = "";
            tbDbPassword.Text = "";
            chkNoPassword.Checked = false;
            lblExisting.Text = "A saved setup exists. The saved token and password are never shown here.";
            lblTokenHint.Text = c.Token.Length > 0 ? "A token is saved. Leave empty to keep the saved value." : lblTokenHint.Text;
            serverOk = true;   // the saved values are exactly the ones that were tested
            dbOk = true;
            UpdateButtons();
            Log.Info("Settings saved from the setup screen.");

            if (!install)
            {
                Notify("Saved.\r\n\r\nIf the service is already installed it picks up the new settings within a few minutes. "
                    + "Otherwise click \"Save and install service\" (or run the program with --install).",
                    "Saved", MessageBoxIcon.Information);
                return;
            }

            string exe = ServiceInstaller.ExePath;
            if (exe.IndexOf("\\Users\\", StringComparison.OrdinalIgnoreCase) >= 0)
            {
                DialogResult dr = MessageBox.Show(this,
                    "The program is running from a personal folder:\r\n" + exe + "\r\n\r\nThe service will keep using this exact file. It is safer to copy the program to a folder like C:\\DoorCardsReader first and run the setup from there.\r\n\r\nInstall the service from here anyway?",
                    "Program location", MessageBoxButtons.YesNo, MessageBoxIcon.Question);
                if (dr != DialogResult.Yes) return;
            }

            int start = Out.Everything.Length;
            int rc = 0;
            ShowResult(lblDbResult, true, "Installing the service...");
            Run(delegate { rc = ServiceInstaller.Install(false); }, delegate
            {
                string text = Out.Everything.Substring(Math.Min(start, Out.Everything.Length)).Trim();
                Notify((rc == 0 ? "Service installed.\r\n\r\n" : "The service could not be installed.\r\n\r\n") + text,
                    "Install service", rc == 0 ? MessageBoxIcon.Information : MessageBoxIcon.Warning);
                ShowResult(lblDbResult, dbOk, "OK: the database test passed earlier.");
            });
        }

        // ---- picture of the form for layout checks (hidden --setup-snapshot option) ---------------------------

        public void RenderTo(string pngPath, bool demoTexts)
        {
            if (demoTexts)
            {
                tbServer.Text = "https://hotel.example.com";
                tbDbPath.Text = "C:\\BTLock\\btlock57.mdb";
                ShowResult(lblServerResult, true, "OK: connected to \"Front desk PC\", hotel time zone Africa/Kinshasa. The server asks for a check every 60 seconds.");
                ShowResult(lblDbResult, false, "The table 'issuedcards' is missing the column(s): disabled_time, computer_name. Is this really BTLock's database file?");
                serverOk = true;
                dbOk = false;
                UpdateButtons();
            }
            // show it far off screen, so that every control is created and laid out, then take the picture
            StartPosition = FormStartPosition.Manual;
            Location = new Point(-20000, -20000);
            Show();
            Application.DoEvents();
            using (Bitmap bmp = new Bitmap(Width, Height))
            {
                DrawToBitmap(bmp, new Rectangle(0, 0, Width, Height));
                bmp.Save(pngPath, System.Drawing.Imaging.ImageFormat.Png);
            }
        }
    }
}
