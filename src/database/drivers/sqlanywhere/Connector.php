<?php
namespace gcf\database\drivers\sqlanywhere;

use gcf\database\ConnectionMode;
use gcf\database\DataBaseConnProps;
use gcf\database\drivers\dataBaseConn;
use gcf\database\drivers\errorDatabaseConnection;
use gcf\database\drivers\errorDatabaseDriver;

class Connector extends dataBaseConn
{
    private DataBaseConnProps $props;
    private ConnectionMode $mode;

    /**
     * baseDades constructor.
     * @param DataBaseConnProps $props
     * @param string $role Not used
     * @param ConnectionMode $mode Connection mode: Normal or Persistent
     * @throws errorDatabaseConnection
     * @throws errorDatabaseDriver
     */
      public function __construct(DataBaseConnProps $props, string $role, ConnectionMode $mode=ConnectionMode::NORMAL)
      {
             $this->props = $props;
             $this->mode = $mode;

             $this->Open();
      }

    public function Open() : void
    {
             $funcConn = ($this->mode == ConnectionMode::NORMAL) ? "sasql_connect" : "sasql_pconnect";
             if (!function_exists($funcConn))
                throw new errorDatabaseDriver("$funcConn not installed in your PHP!");

             $cadConn = "uid={$this->props->user};pwd={$this->props->passwd};{$this->props->cadConn}";
             if (!($this->connDb = @$funcConn($cadConn)))
                throw new errorDatabaseConnection("Error al connecting to {$this->props->cadConn}");

             $this->drvId = "SQLANYWHERE";
    }

      public function Close()
      {
             $this->closeQueries();

             if ($this->connDb !== null)
                @sasql_disconnect($this->connDb);

             $this->connDb = null;
      }

      public function lastError()
      {
             if ($this->connDb === null)
                return "";

             return(sasql_error($this->connDb));
      }
}
