<?php
namespace gcf\database\drivers\firebird;

use gcf\database\ConnectionMode;
use gcf\database\DataBaseConnProps;
use gcf\database\drivers\dataBaseConn;
use gcf\database\drivers\errorDatabaseAutentication;
use gcf\database\drivers\errorDatabaseConnection;
use gcf\database\drivers\errorDatabaseDriver;

class Connector extends dataBaseConn
{
    private DataBaseConnProps $props;

    private string $funcConn;
    private string $role;
    private bool $persistent;

    /**
     * baseDadesFirebird constructor.
     * @param DataBaseConnProps $props
     * @param ?string $my_role
     * @param ConnectionMode $mode
     * @throws errorDatabaseAutentication
     * @throws errorDatabaseConnection
     * @throws errorDatabaseDriver
     */

    public function __construct(DataBaseConnProps $props, ?string $my_role = "", ConnectionMode $mode = ConnectionMode::NORMAL)
    {
        $this->persistent = ($mode === ConnectionMode::PERSISTENT);
        $this->funcConn = $this->persistent ? "ibase_pconnect" : "ibase_connect";
        if (!function_exists($this->funcConn))
            throw new errorDatabaseDriver("No hi ha instal.lat el driver de Firebird!");

        $this->role = (string) $my_role;
        $this->drvId = "INTERBASE";
        $this->props = $props;

        $this->Open();
    }

    /**
     * @throws errorDatabaseConnection
     * @throws errorDatabaseAutentication
     */
    public function Open() : void
    {
        $funcConn = $this->funcConn;

        // php-firebird 6.x, amb ibase.reuse_connections=1 (defecte), retorna el
        // MATEIX resource per a credencials iguals: dos Connector compartirien
        // l'attach i tancar-ne un trencaria l'altre. Amb reuse=0 cada Connector
        // té el seu attach (semantica pre-6.x). En mode persistent NO ho forcem:
        // reuse=0 hi desactivaria el pooling (l'extensio baixa a enllaç normal).
        $reuse = null;
        if (!$this->persistent && ($iniReuse = ini_get('ibase.reuse_connections')) !== false) {
            $reuse = $iniReuse;
            @ini_set('ibase.reuse_connections', '0');
        }

        try {
            $args = [$this->props->cadConn, $this->props->user, $this->props->passwd, 'UTF8', 0, 3];
            if ($this->role !== '')
                $args[] = $this->role;

            $this->connDb = @$funcConn(...$args);
        } finally {
            if ($reuse !== null)
                @ini_set('ibase.reuse_connections', $reuse);
        }

        if (!is_resource($this->connDb))
        {
            $error = $this->lastError();
            if (str_contains($error, "Your user name and password are not defined"))
                throw new errorDatabaseAutentication("Error d'autenticació: ".$error);

            throw new errorDatabaseConnection("Error al connectar a {$this->props->cadConn}: $error");
        }
    }

    public function Close() : void
    {
        // Primer alliberem els statements/resultats que encara pengen d'aquesta
        // connexió. En 6.x un statement conté un punter a la connexió i no és
        // segur tancar aquesta abans que ell.
        $this->closeQueries();

        if (is_resource($this->connDb))
            @ibase_close($this->connDb);

        // Un cop tancat, el resource ja no és vàlid. Sense aquest null els
        // destructors següents tornaven a cridar ibase_close() sobre ell.
        $this->connDb = null;
    }

    public function lastError() : string
    {
        // ibase_errmsg() torna false quan no hi ha error (6.x); el tipus de
        // retorn d'aquest mètode és string.
        return (string) @ibase_errmsg();
    }
}
