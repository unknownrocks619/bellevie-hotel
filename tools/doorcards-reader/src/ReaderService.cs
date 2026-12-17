using System;
using System.Collections.Generic;
using System.ServiceProcess;
using System.Threading;

namespace DoorCardsReader
{
    /// <summary>The loop behind the Windows service. It never lets an exception end it; it ends only when the stop signal is set.</summary>
    internal static class ServiceLoop
    {
        public static void Run(WaitHandle stop)
        {
            PollLoop loop = null;
            DateTime cfgStamp = DateTime.MinValue;
            string lastConfigProblem = null;

            while (true)
            {
                int waitSeconds = 30;
                try
                {
                    DateTime stamp = ConfigStore.LastWriteUtc();
                    if (loop == null || stamp != cfgStamp)
                    {
                        // first start, or the setup screen saved new settings: (re)load them
                        cfgStamp = stamp;
                        string problem = null;
                        AppConfig cfg = null;
                        try
                        {
                            cfg = ConfigStore.Load();
                            List<string> p = cfg.Problems(true);
                            if (p.Count > 0) problem = string.Join(" ", p.ToArray());
                        }
                        catch (ConfigException ex)
                        {
                            problem = ex.Message;
                        }
                        if (problem != null)
                        {
                            loop = null;
                            if (problem != lastConfigProblem) Log.Error("Settings problem: " + problem + " The service keeps waiting for valid settings.");
                            lastConfigProblem = problem;
                        }
                        else
                        {
                            lastConfigProblem = null;
                            loop = new PollLoop(cfg, stop);
                            Log.Info("Settings loaded. Server: " + cfg.ServerUrl + " | database: " + cfg.DbPath);
                        }
                    }

                    if (loop != null)
                    {
                        loop.RunCycle(false);
                        waitSeconds = loop.WaitSeconds();
                    }
                }
                catch (Exception ex)
                {
                    Log.Error("Unexpected problem (the service keeps running): " + Log.Short(ex));
                    waitSeconds = 30;
                }

                try
                {
                    if (stop.WaitOne(waitSeconds * 1000)) break;
                }
                catch (Exception)
                {
                    break;
                }
            }
        }
    }

    internal class ReaderService : ServiceBase
    {
        private Thread worker;
        private readonly ManualResetEvent stop = new ManualResetEvent(false);

        public ReaderService()
        {
            ServiceName = App.ServiceName;
            CanStop = true;
            CanShutdown = true;
            CanPauseAndContinue = false;
            AutoLog = false;
        }

        protected override void OnStart(string[] args)
        {
            Log.Info("Service starting (version " + App.Version + ", settings folder " + ConfigStore.Dir + ").");
            worker = new Thread(delegate()
            {
                try { ServiceLoop.Run(stop); }
                catch (Exception ex) { Log.Error("The polling thread ended unexpectedly: " + Log.Short(ex)); }
            });
            worker.IsBackground = true;
            worker.Name = "DoorCardsReader-poll";
            worker.Start();
        }

        protected override void OnStop()
        {
            Log.Info("Service stopping.");
            stop.Set();
            Thread w = worker;
            if (w != null && !w.Join(8000)) Log.Warn("The polling thread did not finish within 8 seconds; stopping anyway.");
            Log.Info("Service stopped.");
        }

        protected override void OnShutdown()
        {
            OnStop();
        }
    }
}
