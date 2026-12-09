// Programa que enciende y apaga TV UMSA Lab (MariaDB + Apache + PHP) en un equipo con Windows.
// Se compila con el csc.exe de .NET Framework que trae Windows (C# 5).
// Opciones: --sin-navegador (no abre la ventana de la aplicación), --detener (apaga la copia abierta).
using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Net;
using System.Net.NetworkInformation;
using System.Net.Sockets;
using System.Security.Cryptography;
using System.Text;
using System.Threading;
using System.Windows.Forms;

namespace TvUmsaLab
{
    static class Programa
    {
        [STAThread]
        static void Main(string[] argumentos)
        {
            var rutas = new Rutas(AppDomain.CurrentDomain.BaseDirectory);
            var opciones = new List<string>(argumentos);
            string sello = Sello(rutas.Raiz);
            var evento = new EventWaitHandle(false, EventResetMode.AutoReset, "TVUMSALab-detener-" + sello);

            bool primera;
            using (var candado = new Mutex(true, "TVUMSALab-" + sello, out primera))
            {
                if (opciones.Contains("--detener"))
                {
                    if (primera) { return; }
                    evento.Set();
                    try { candado.WaitOne(TimeSpan.FromSeconds(90)); } catch (AbandonedMutexException) { }
                    return;
                }
                if (!primera)
                {
                    // Ya está abierto: solo se muestra otra vez la aplicación.
                    var motor = new Motor(rutas);
                    int puerto = motor.PuertoWebGuardado();
                    if (puerto > 0) { Motor.AbrirNavegador(puerto); }
                    return;
                }

                Application.EnableVisualStyles();
                Application.SetCompatibleTextRenderingDefault(false);
                Application.Run(new Ventana(new Motor(rutas), evento, !opciones.Contains("--sin-navegador")));
            }
        }

        static string Sello(string texto)
        {
            using (var md5 = MD5.Create())
            {
                return BitConverter.ToString(md5.ComputeHash(Encoding.UTF8.GetBytes(texto.ToLowerInvariant()))).Replace("-", "");
            }
        }
    }

    class Rutas
    {
        public readonly string Raiz, App, Php, Apache, Maria, Node, Datos, Base, Respaldos, Registros, Estado;

        public Rutas(string raiz)
        {
            Raiz = Path.GetFullPath(raiz).TrimEnd('\\');
            App = Raiz + "\\app";
            Php = Raiz + "\\motor\\php";
            Apache = Raiz + "\\motor\\apache";
            Maria = Raiz + "\\motor\\mariadb";
            Node = Raiz + "\\motor\\node\\node.exe";
            Datos = Raiz + "\\datos";
            Base = Datos + "\\mariadb";
            Respaldos = Raiz + "\\respaldos";
            Registros = Raiz + "\\registros";
            Estado = Datos + "\\en_marcha.txt";
        }

        public static string Barra(string ruta) { return ruta.Replace('\\', '/'); }
    }

    class Motor
    {
        public const int RESPALDOS_A_GUARDAR = 14;
        const string NOMBRE_BASE = "tvumsa_tiktok";

        public readonly Rutas Rutas;
        public int PuertoWeb, PuertoBase;
        public Action<string> Avisar = delegate { };

        public Motor(Rutas rutas) { Rutas = rutas; }

        // ---------- Arranque ----------

        public void Encender()
        {
            Directory.CreateDirectory(Rutas.Datos);
            Directory.CreateDirectory(Rutas.Datos + "\\sesiones");
            Directory.CreateDirectory(Rutas.Datos + "\\temporal");
            Directory.CreateDirectory(Rutas.Respaldos);
            Directory.CreateDirectory(Rutas.Registros);

            foreach (char c in Rutas.Raiz)
            {
                if (c > 126) { throw new Exception("La carpeta de instalación tiene letras con acento o ñ:\n" + Rutas.Raiz + "\n\nInstala el programa en C:\\TVUMSALab."); }
            }

            ApagarRestos();

            PuertoBase = PuertoLibre(3390);
            PuertoWeb = PuertoLibre(8765);

            EscribirPhpIni();
            EscribirMyIni();

            if (!Directory.Exists(Rutas.Base))
            {
                CrearBaseInicial();
            }

            Avisar("Encendiendo la base de datos…");
            EncenderBase();
            GuardarEstado();

            Avisar("Guardando un respaldo…");
            try { Respaldar(); }
            catch (Exception e) { Anotar("No se pudo respaldar al abrir: " + e.Message); }

            Avisar("Encendiendo la aplicación…");
            EncenderWeb();
        }

        void CrearBaseInicial()
        {
            Avisar("Primera vez: preparando la base de datos (puede tardar un minuto)…");
            string nueva = Rutas.Datos + "\\mariadb_nueva";
            if (Directory.Exists(nueva)) { Directory.Delete(nueva, true); } // intento anterior que no terminó

            Ejecutar(Rutas.Maria + "\\bin\\mysql_install_db.exe", "--datadir=\"" + nueva + "\"", 180);

            string definitiva = Rutas.Base;
            EscribirMyIni(nueva);
            Process servidor = LanzarBase();
            try
            {
                EsperarBase(servidor);
                Cliente("mysql.exe", "-e \"CREATE DATABASE " + NOMBRE_BASE + " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci\"", null, 60);
                string inicial = Rutas.Raiz + "\\datos_iniciales\\tvumsa.sql";
                if (!File.Exists(inicial)) { throw new Exception("Falta el archivo de datos iniciales."); }
                Cliente("mysql.exe", NOMBRE_BASE, inicial, 600);
            }
            finally
            {
                ApagarBase();
                servidor.WaitForExit(60000);
            }

            Directory.Move(nueva, definitiva);
            EscribirMyIni();
        }

        void EscribirMyIni() { EscribirMyIni(Rutas.Base); }

        void EscribirMyIni(string carpetaDatos)
        {
            var t = new StringBuilder();
            t.AppendLine("[mysqld]");
            t.AppendLine("basedir=\"" + Rutas.Barra(Rutas.Maria) + "\"");
            t.AppendLine("datadir=\"" + Rutas.Barra(carpetaDatos) + "\"");
            t.AppendLine("tmpdir=\"" + Rutas.Barra(Rutas.Datos + "\\temporal") + "\"");
            t.AppendLine("port=" + PuertoBase);
            t.AppendLine("bind-address=127.0.0.1");
            t.AppendLine("character-set-server=utf8mb4");
            t.AppendLine("collation-server=utf8mb4_general_ci");
            t.AppendLine("sql_mode=NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION");
            t.AppendLine("max_allowed_packet=64M");
            t.AppendLine("innodb_buffer_pool_size=128M");
            t.AppendLine("innodb_flush_log_at_trx_commit=1");
            t.AppendLine("log_error=\"" + Rutas.Barra(Rutas.Registros + "\\mariadb.log") + "\"");
            File.WriteAllText(Rutas.Datos + "\\my.ini", t.ToString(), Encoding.ASCII);
        }

        void EscribirPhpIni()
        {
            string certificados = Rutas.Barra(Rutas.Apache + "\\bin\\curl-ca-bundle.crt");
            var t = new StringBuilder();
            t.AppendLine("[PHP]");
            t.AppendLine("extension_dir=\"" + Rutas.Barra(Rutas.Php + "\\ext") + "\"");
            foreach (string x in new[] { "curl", "fileinfo", "mbstring", "openssl", "pdo_mysql" }) { t.AppendLine("extension=" + x); }
            t.AppendLine("date.timezone=America/La_Paz");
            t.AppendLine("default_charset=UTF-8");
            t.AppendLine("memory_limit=512M");
            t.AppendLine("max_execution_time=120");
            t.AppendLine("short_open_tag=Off");
            t.AppendLine("expose_php=Off");
            t.AppendLine("display_errors=Off");
            t.AppendLine("log_errors=On");
            t.AppendLine("error_log=\"" + Rutas.Barra(Rutas.Registros + "\\php.log") + "\"");
            t.AppendLine("session.save_path=\"" + Rutas.Barra(Rutas.Datos + "\\sesiones") + "\"");
            t.AppendLine("upload_tmp_dir=\"" + Rutas.Barra(Rutas.Datos + "\\temporal") + "\"");
            t.AppendLine("curl.cainfo=\"" + certificados + "\"");
            t.AppendLine("openssl.cafile=\"" + certificados + "\"");
            File.WriteAllText(Rutas.Php + "\\php.ini", t.ToString(), Encoding.ASCII);
        }

        void EncenderBase()
        {
            Process servidor = LanzarBase();
            EsperarBase(servidor);
        }

        Process LanzarBase()
        {
            var inicio = Preparar(Rutas.Maria + "\\bin\\mysqld.exe", "--defaults-file=\"" + Rutas.Datos + "\\my.ini\"");
            // IMPRESCINDIBLE: sin canales de entrada y salida, mysqld se cae al apagarse (código 0x80000003)
            // en vez de cerrar la base, y eso puede dañarla. No quitar estas redirecciones.
            inicio.RedirectStandardInput = true;
            inicio.RedirectStandardOutput = true;
            inicio.RedirectStandardError = true;
            Process servidor = Process.Start(inicio);
            servidor.OutputDataReceived += delegate(object o, DataReceivedEventArgs e) { };
            servidor.ErrorDataReceived += delegate(object o, DataReceivedEventArgs e) { };
            servidor.BeginOutputReadLine();
            servidor.BeginErrorReadLine();
            return servidor;
        }

        void EsperarBase(Process servidor)
        {
            for (int i = 0; i < 240; i++)
            {
                if (servidor.HasExited) { break; }
                if (BaseResponde()) { return; }
                Thread.Sleep(500);
            }
            throw new Exception("La base de datos no arrancó. Revisa registros\\mariadb.log");
        }

        bool BaseResponde()
        {
            try { Cliente("mysqladmin.exe", "ping", null, 10); return true; }
            catch (Exception) { return false; }
        }

        void EncenderWeb()
        {
            string conf = Rutas.Datos + "\\httpd.conf";
            string apache = Rutas.Barra(Rutas.Apache);
            string php = Rutas.Barra(Rutas.Php);
            string app = Rutas.Barra(Rutas.App);
            var t = new StringBuilder();
            t.AppendLine("ServerRoot \"" + apache + "\"");
            t.AppendLine("Listen 127.0.0.1:" + PuertoWeb);
            t.AppendLine("ServerName 127.0.0.1:" + PuertoWeb);
            foreach (string m in new[] { "access_compat", "alias", "authz_core", "authz_host", "dir", "env", "headers", "log_config", "mime", "rewrite", "setenvif" })
            {
                t.AppendLine("LoadModule " + m + "_module modules/mod_" + m + ".so");
            }
            t.AppendLine("LoadFile \"" + php + "/php8ts.dll\"");
            t.AppendLine("LoadModule php_module \"" + php + "/php8apache2_4.dll\"");
            t.AppendLine("PHPIniDir \"" + php + "\"");
            t.AppendLine("PidFile \"" + Rutas.Barra(Rutas.Datos + "\\httpd.pid") + "\"");
            t.AppendLine("ErrorLog \"" + Rutas.Barra(Rutas.Registros + "\\apache.log") + "\"");
            t.AppendLine("LogLevel warn");
            t.AppendLine("TypesConfig conf/mime.types");
            t.AppendLine("ThreadsPerChild 50");
            t.AppendLine("ThreadStackSize 8388608");
            t.AppendLine("EnableSendfile Off");
            t.AppendLine("AcceptFilter http none");
            t.AppendLine("ServerTokens Prod");
            t.AppendLine("DocumentRoot \"" + app + "\"");
            t.AppendLine("<Directory \"" + app + "\">");
            t.AppendLine("    AllowOverride All");
            t.AppendLine("    Require all granted");
            t.AppendLine("</Directory>");
            t.AppendLine("DirectoryIndex index.php");
            t.AppendLine("<FilesMatch \"\\.php$\">");
            t.AppendLine("    SetHandler application/x-httpd-php");
            t.AppendLine("</FilesMatch>");
            File.WriteAllText(conf, t.ToString(), Encoding.ASCII);

            var inicio = Preparar(Rutas.Apache + "\\bin\\httpd.exe", "-f \"" + conf + "\"");
            inicio.RedirectStandardError = true;
            Process web = Process.Start(inicio);
            var errores = new StringBuilder();
            web.ErrorDataReceived += delegate(object o, DataReceivedEventArgs e) { if (e.Data != null) { errores.AppendLine(e.Data); } };
            web.BeginErrorReadLine();

            for (int i = 0; i < 60; i++)
            {
                if (web.HasExited) { break; }
                if (Escucha(PuertoWeb)) { return; }
                Thread.Sleep(500);
            }
            Anotar("Apache: " + errores);
            throw new Exception("La aplicación no arrancó. Revisa registros\\apache.log y registros\\programa.log");
        }

        // ---------- Apagado ----------

        public bool HayActualizacionEnCurso() { return Procesos(Rutas.Php + "\\php.exe").Count > 0; }

        public void Apagar()
        {
            Matar(Rutas.Apache + "\\bin\\httpd.exe");
            Matar(Rutas.Php + "\\php.exe");
            Matar(Rutas.Node);
            if (PuertoBase > 0) { ApagarBase(); }
            for (int i = 0; i < 120 && Procesos(Rutas.Maria + "\\bin\\mysqld.exe").Count > 0; i++) { Thread.Sleep(500); }
            if (Procesos(Rutas.Maria + "\\bin\\mysqld.exe").Count == 0 && File.Exists(Rutas.Estado)) { File.Delete(Rutas.Estado); }
        }

        void ApagarBase()
        {
            try { Cliente("mysqladmin.exe", "shutdown", null, 90); }
            catch (Exception e) { Anotar("Apagado de la base: " + e.Message); }
        }

        /** Si la vez anterior se cerró de golpe, apaga bien lo que haya quedado encendido de ESTA instalación. */
        void ApagarRestos()
        {
            Matar(Rutas.Apache + "\\bin\\httpd.exe");
            Matar(Rutas.Php + "\\php.exe");
            if (Procesos(Rutas.Maria + "\\bin\\mysqld.exe").Count == 0) { return; }

            Avisar("Cerrando la sesión anterior…");
            string[] guardado = LeerEstado();
            if (guardado != null)
            {
                PuertoBase = int.Parse(guardado[1]);
                ApagarBase();
            }
            for (int i = 0; i < 60 && Procesos(Rutas.Maria + "\\bin\\mysqld.exe").Count > 0; i++) { Thread.Sleep(500); }
            if (Procesos(Rutas.Maria + "\\bin\\mysqld.exe").Count > 0)
            {
                throw new Exception("La base de datos de la vez anterior sigue encendida. Reinicia el equipo y vuelve a abrir el programa.");
            }
        }

        // ---------- Respaldos ----------

        public string Respaldar()
        {
            string raiz = Rutas.Respaldos + "\\tvumsa_" + DateTime.Now.ToString("yyyy-MM-dd_HH-mm-ss");
            string nombre = raiz + ".sql";
            // Dos respaldos en el mismo segundo (p. ej. al restaurar) no pueden pisarse.
            for (int i = 2; File.Exists(nombre); i++) { nombre = raiz + "_" + i + ".sql"; }
            string parcial = nombre + ".parcial";
            Cliente("mysqldump.exe", "--single-transaction --routines --default-character-set=utf8mb4 --result-file=\"" + parcial + "\" " + NOMBRE_BASE, null, 600);
            if (!RespaldoCompleto(parcial)) { throw new Exception("El respaldo quedó incompleto."); }
            File.Move(parcial, nombre);

            var todos = new List<string>(Directory.GetFiles(Rutas.Respaldos, "tvumsa_*.sql"));
            todos.Sort(StringComparer.OrdinalIgnoreCase);
            for (int i = 0; i < todos.Count - RESPALDOS_A_GUARDAR; i++) { File.Delete(todos[i]); }
            return nombre;
        }

        public static bool RespaldoCompleto(string archivo)
        {
            if (!File.Exists(archivo)) { return false; }
            using (var f = File.OpenRead(archivo))
            {
                f.Seek(Math.Max(0, f.Length - 300), SeekOrigin.Begin);
                using (var lector = new StreamReader(f)) { return lector.ReadToEnd().Contains("-- Dump completed"); }
            }
        }

        public void Restaurar(string archivo)
        {
            if (!RespaldoCompleto(archivo)) { throw new Exception("Ese archivo no es un respaldo completo."); }
            // Copia aparte antes de leerlo: el respaldo de seguridad podría hacer que la limpieza borre el elegido.
            string copia = Rutas.Datos + "\\temporal\\restaurar.sql";
            File.Copy(archivo, copia, true);
            Respaldar();
            Cliente("mysql.exe", "--default-character-set=utf8mb4 " + NOMBRE_BASE, copia, 900);
            File.Delete(copia);
        }

        // ---------- Ayudas ----------

        ProcessStartInfo Preparar(string programa, string argumentos)
        {
            var inicio = new ProcessStartInfo(programa, argumentos);
            inicio.UseShellExecute = false;
            inicio.CreateNoWindow = true;
            inicio.WorkingDirectory = Path.GetDirectoryName(programa);
            inicio.EnvironmentVariables["PHPRC"] = Rutas.Php;
            inicio.EnvironmentVariables["NODE_BINARIO"] = Rutas.Barra(Rutas.Node);
            inicio.EnvironmentVariables["TVU_DB_PUERTO"] = PuertoBase.ToString();
            inicio.EnvironmentVariables["PATH"] = Rutas.Php + ";" + Environment.GetEnvironmentVariable("PATH");
            return inicio;
        }

        /** Ejecuta mysql, mysqldump o mysqladmin contra la base propia. $entrada: archivo que se le pasa por la entrada. */
        void Cliente(string programa, string argumentos, string entrada, int segundos)
        {
            Ejecutar(Rutas.Maria + "\\bin\\" + programa,
                "--no-defaults -h127.0.0.1 -P" + PuertoBase + " -uroot " + argumentos, segundos, entrada);
        }

        void Ejecutar(string programa, string argumentos, int segundos) { Ejecutar(programa, argumentos, segundos, null); }

        void Ejecutar(string programa, string argumentos, int segundos, string entrada)
        {
            var inicio = Preparar(programa, argumentos);
            inicio.RedirectStandardError = true;
            inicio.RedirectStandardOutput = true;
            inicio.RedirectStandardInput = true;
            using (var proceso = Process.Start(inicio))
            {
                var errores = new StringBuilder();
                proceso.ErrorDataReceived += delegate(object o, DataReceivedEventArgs e) { if (e.Data != null) { errores.AppendLine(e.Data); } };
                proceso.OutputDataReceived += delegate(object o, DataReceivedEventArgs e) { };
                proceso.BeginErrorReadLine();
                proceso.BeginOutputReadLine();
                if (entrada != null)
                {
                    using (var origen = File.OpenRead(entrada)) { origen.CopyTo(proceso.StandardInput.BaseStream); }
                }
                proceso.StandardInput.Close();
                if (!proceso.WaitForExit(segundos * 1000))
                {
                    proceso.Kill();
                    throw new Exception(Path.GetFileName(programa) + " tardó demasiado.");
                }
                proceso.WaitForExit();
                if (proceso.ExitCode != 0) { throw new Exception(Path.GetFileName(programa) + ": " + errores.ToString().Trim()); }
            }
        }

        static List<Process> Procesos(string ejecutable)
        {
            var lista = new List<Process>();
            foreach (var p in Process.GetProcessesByName(Path.GetFileNameWithoutExtension(ejecutable)))
            {
                try
                {
                    if (string.Equals(p.MainModule.FileName, Path.GetFullPath(ejecutable), StringComparison.OrdinalIgnoreCase)) { lista.Add(p); }
                }
                catch (Exception) { /* procesos de otros usuarios: no son nuestros */ }
            }
            return lista;
        }

        /** Cierra solo los procesos cuyo ejecutable está dentro de esta instalación. */
        static void Matar(string ejecutable)
        {
            foreach (var p in Procesos(ejecutable))
            {
                try { p.Kill(); p.WaitForExit(10000); }
                catch (Exception) { }
            }
        }

        static bool Escucha(int puerto)
        {
            foreach (var p in IPGlobalProperties.GetIPGlobalProperties().GetActiveTcpListeners())
            {
                if (p.Port == puerto) { return true; }
            }
            return false;
        }

        static int PuertoLibre(int desde)
        {
            for (int p = desde; p < desde + 50; p++)
            {
                if (Escucha(p)) { continue; }
                try
                {
                    var prueba = new TcpListener(IPAddress.Loopback, p);
                    prueba.Start();
                    prueba.Stop();
                    return p;
                }
                catch (SocketException) { }
            }
            throw new Exception("No hay puertos libres a partir del " + desde + ".");
        }

        void GuardarEstado() { File.WriteAllText(Rutas.Estado, PuertoWeb + "\n" + PuertoBase); }

        string[] LeerEstado()
        {
            if (!File.Exists(Rutas.Estado)) { return null; }
            var l = File.ReadAllLines(Rutas.Estado);
            return l.Length >= 2 ? l : null;
        }

        public int PuertoWebGuardado()
        {
            var l = LeerEstado();
            int p;
            return l != null && int.TryParse(l[0], out p) ? p : 0;
        }

        public void Anotar(string texto)
        {
            try
            {
                Directory.CreateDirectory(Rutas.Registros);
                File.AppendAllText(Rutas.Registros + "\\programa.log", DateTime.Now.ToString("yyyy-MM-dd HH:mm:ss") + " " + texto + Environment.NewLine);
            }
            catch (Exception) { }
        }

        public static void AbrirNavegador(int puerto)
        {
            string direccion = "http://127.0.0.1:" + puerto + "/";
            foreach (var carpeta in new[] { Environment.GetFolderPath(Environment.SpecialFolder.ProgramFilesX86), Environment.GetEnvironmentVariable("ProgramW6432") })
            {
                if (string.IsNullOrEmpty(carpeta)) { continue; }
                string edge = carpeta + "\\Microsoft\\Edge\\Application\\msedge.exe";
                if (File.Exists(edge))
                {
                    Process.Start(edge, "--app=" + direccion);
                    return;
                }
            }
            Process.Start(direccion);
        }
    }

    class Ventana : Form
    {
        readonly Motor motor;
        readonly bool abrirNavegador;
        readonly Label estado = new Label(), internet = new Label(), disco = new Label();
        readonly Button abrir = new Button(), respaldar = new Button(), restaurar = new Button(), carpeta = new Button(), salir = new Button();
        readonly System.Windows.Forms.Timer reloj = new System.Windows.Forms.Timer();
        bool listo, ocupado, apagando, apagado;

        public Ventana(Motor motor, EventWaitHandle detener, bool abrirNavegador)
        {
            this.motor = motor;
            this.abrirNavegador = abrirNavegador;

            Text = "TV UMSA Lab";
            try { Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath); } // el logo incrustado en el .exe
            catch (Exception) { /* sin icono propio, se usa el de Windows */ }
            ClientSize = new Size(440, 330);
            FormBorderStyle = FormBorderStyle.FixedSingle;
            MaximizeBox = false;
            StartPosition = FormStartPosition.CenterScreen;
            Font = new Font("Segoe UI", 9.5f);
            BackColor = Color.White;

            var titulo = new Label { Text = "TV UMSA Lab", Font = new Font("Segoe UI", 18f, FontStyle.Bold), ForeColor = Color.FromArgb(26, 58, 107), Bounds = new Rectangle(20, 12, 400, 36) };
            estado.Bounds = new Rectangle(22, 54, 400, 40);
            internet.Bounds = new Rectangle(22, 96, 400, 22);
            disco.Bounds = new Rectangle(22, 118, 400, 22);
            disco.ForeColor = Color.FromArgb(176, 42, 55);

            Boton(abrir, "Abrir la aplicación", 20, 146, 400, delegate { Motor.AbrirNavegador(motor.PuertoWeb); });
            Boton(respaldar, "Respaldar ahora", 20, 190, 196, delegate { EnSegundoPlano("Guardando un respaldo…", delegate { motor.Respaldar(); }, "Respaldo guardado."); });
            Boton(restaurar, "Restaurar un respaldo…", 224, 190, 196, delegate { ElegirRespaldo(); });
            Boton(carpeta, "Ver la carpeta de respaldos", 20, 234, 400, delegate { Process.Start("explorer.exe", "\"" + motor.Rutas.Respaldos + "\""); });
            Boton(salir, "Cerrar y apagar", 20, 278, 400, delegate { Close(); });

            Controls.Add(titulo);
            Controls.Add(estado);
            Controls.Add(internet);
            Controls.Add(disco);
            Habilitar(false);

            motor.Avisar = delegate(string t) { EnVentana(delegate { estado.Text = t; }); };
            Shown += delegate { Arrancar(); };
            FormClosing += AlCerrar;

            reloj.Interval = 15000;
            reloj.Tick += delegate { Revisar(); };

            ThreadPool.RegisterWaitForSingleObject(detener, delegate { EnVentana(delegate { Apagar(); }); }, null, Timeout.Infinite, true);
        }

        void Boton(Button b, string texto, int x, int y, int ancho, EventHandler accion)
        {
            b.Text = texto;
            b.Bounds = new Rectangle(x, y, ancho, 36);
            b.Click += accion;
            Controls.Add(b);
        }

        void Habilitar(bool si)
        {
            abrir.Enabled = respaldar.Enabled = restaurar.Enabled = si;
        }

        void EnVentana(Action accion)
        {
            if (IsHandleCreated && !IsDisposed) { BeginInvoke(accion); }
        }

        void Arrancar()
        {
            estado.Text = "Iniciando…";
            Revisar();
            reloj.Start();
            ocupado = true;
            new Thread(delegate()
            {
                try
                {
                    motor.Encender();
                    EnVentana(delegate
                    {
                        listo = true;
                        ocupado = false;
                        estado.Text = "Funcionando. Deja esta ventana abierta (puedes minimizarla).";
                        Habilitar(true);
                        if (abrirNavegador) { Motor.AbrirNavegador(motor.PuertoWeb); }
                    });
                }
                catch (Exception e)
                {
                    motor.Anotar("Arranque: " + e);
                    try { motor.Apagar(); } catch (Exception) { }
                    EnVentana(delegate
                    {
                        ocupado = false;
                        estado.Text = "No se pudo iniciar.";
                        MessageBox.Show(this, e.Message, "TV UMSA Lab", MessageBoxButtons.OK, MessageBoxIcon.Error);
                    });
                }
            }) { IsBackground = true }.Start();
        }

        void Revisar()
        {
            try
            {
                var unidad = new DriveInfo(Path.GetPathRoot(motor.Rutas.Raiz));
                long libre = unidad.AvailableFreeSpace / (1024 * 1024);
                disco.Text = libre < 1024 ? "Queda poco espacio en " + unidad.Name + " (" + libre + " MB). Libera espacio." : "";
            }
            catch (Exception) { }

            new Thread(delegate()
            {
                bool hay = false;
                try
                {
                    using (var c = new TcpClient())
                    {
                        var intento = c.BeginConnect("www.google.com", 443, null, null);
                        hay = intento.AsyncWaitHandle.WaitOne(4000) && c.Connected;
                    }
                }
                catch (Exception) { }
                EnVentana(delegate
                {
                    internet.Text = hay ? "Internet: conectado" : "Sin internet: se ven los datos guardados, no se puede actualizar.";
                    internet.ForeColor = hay ? Color.FromArgb(25, 135, 84) : Color.FromArgb(176, 42, 55);
                });
            }) { IsBackground = true }.Start();
        }

        void EnSegundoPlano(string mientras, Action tarea, string despues)
        {
            string antes = estado.Text;
            estado.Text = mientras;
            ocupado = true;
            Habilitar(false);
            new Thread(delegate()
            {
                Exception fallo = null;
                try { tarea(); }
                catch (Exception e) { fallo = e; motor.Anotar(e.ToString()); }
                EnVentana(delegate
                {
                    ocupado = false;
                    Habilitar(true);
                    estado.Text = antes;
                    MessageBox.Show(this, fallo == null ? despues : fallo.Message, "TV UMSA Lab", MessageBoxButtons.OK,
                        fallo == null ? MessageBoxIcon.Information : MessageBoxIcon.Error);
                });
            }) { IsBackground = true }.Start();
        }

        void ElegirRespaldo()
        {
            using (var dialogo = new OpenFileDialog { InitialDirectory = motor.Rutas.Respaldos, Filter = "Respaldos (*.sql)|*.sql" })
            {
                if (dialogo.ShowDialog(this) != DialogResult.OK) { return; }
                var seguro = MessageBox.Show(this, "Los datos actuales se reemplazarán por los de:\n" + Path.GetFileName(dialogo.FileName) +
                    "\n\nAntes se guarda un respaldo de lo actual. ¿Continuar?", "Restaurar", MessageBoxButtons.YesNo, MessageBoxIcon.Warning, MessageBoxDefaultButton.Button2);
                if (seguro != DialogResult.Yes) { return; }
                string archivo = dialogo.FileName;
                EnSegundoPlano("Restaurando… no cierres el programa.", delegate { motor.Restaurar(archivo); }, "Datos restaurados.");
            }
        }

        void AlCerrar(object origen, FormClosingEventArgs e)
        {
            if (apagado) { return; }
            if (e.CloseReason == CloseReason.WindowsShutDown)
            {
                // Windows se está apagando: se cierra la base sin preguntar.
                try { motor.Apagar(); } catch (Exception x) { motor.Anotar(x.ToString()); }
                return;
            }

            e.Cancel = true;
            if (apagando) { return; }
            if (ocupado)
            {
                MessageBox.Show(this, "Espera a que termine la tarea actual.", "TV UMSA Lab", MessageBoxButtons.OK, MessageBoxIcon.Information);
                return;
            }
            if (listo && motor.HayActualizacionEnCurso() &&
                MessageBox.Show(this, "Hay una actualización de datos en curso. Si cierras ahora se interrumpe. ¿Cerrar igual?", "TV UMSA Lab",
                    MessageBoxButtons.YesNo, MessageBoxIcon.Question, MessageBoxDefaultButton.Button2) != DialogResult.Yes)
            {
                return;
            }
            Apagar();
        }

        void Apagar()
        {
            if (apagando) { return; }
            apagando = true;
            reloj.Stop();
            Habilitar(false);
            salir.Enabled = false;
            estado.Text = "Apagando de forma segura…";
            new Thread(delegate()
            {
                try { motor.Apagar(); }
                catch (Exception e) { motor.Anotar(e.ToString()); }
                EnVentana(delegate { apagado = true; Close(); });
            }) { IsBackground = true }.Start();
        }
    }
}
