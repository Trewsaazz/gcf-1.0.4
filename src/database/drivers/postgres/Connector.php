<?php

namespace gcf\database\drivers\postgres;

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
     * @param DataBaseConnProps $props
     * @param string $role
     * @param ConnectionMode $mode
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
             $funcConn = ($this->mode == ConnectionMode::NORMAL) ? "pg_connect" : "pg_pconnect";
             if (!function_exists($funcConn))
                throw new errorDatabaseDriver("$funcConn not installed in your PHP!");

             $cadConn = "{$this->props->cadConn} user={$this->props->user} password={$this->props->passwd}";

             if (!($this->connDb = @$funcConn($cadConn)))
                throw new errorDatabaseConnection("Error connecting to PostgresSQL");
    }

      public function Close()
      {
             $this->closeQueries();

             if ($this->connDb !== null)
                @pg_close($this->connDb);

             $this->connDb = null;
      }

      public function lastError()
      {
             if ($this->connDb === null)
                return "";

             return pg_errormessage($this->connDb);
      }

      public function __destruct()
      {
	    $this->Close();
      }
}
