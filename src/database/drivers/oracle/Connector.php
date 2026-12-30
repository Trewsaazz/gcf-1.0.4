<?php
namespace gcf\database\drivers\oracle;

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
     * baseDadesOracle constructor.
     * @param DataBaseConnProps $props Connection properties
     * @param string $role Not used
     * @param ConnectionMode $mode Connection mode: Normal or Persistent
     * @throws errorDatabaseConnection
     * @throws errorDatabaseDriver
     */
      public function __construct(DataBaseConnProps $props, string $role, ConnectionMode $mode = ConnectionMode::NORMAL)
      {
             $this->props = $props;
             $this->mode = $mode;

             $this->Open();
      }

    public function Open() : void
    {
             $funcConn = ($this->mode == ConnectionMode::NORMAL) ? "ocilogon" : "ociplogon";
             if (!function_exists($funcConn))
                throw new errorDatabaseDriver("$funcConn not installed in your PHP!");

             if (!($this->connDb = @$funcConn($this->props->user, $this->props->passwd, $this->props->cadConn)))
                throw new errorDatabaseConnection("Error connecting to: ".$this->props->cadConn);

             $this->cadConn = $this->props->cadConn;
    }

      public function Close()
      {
             $this->closeQueries();

             if ($this->connDb !== null)
                @ocilogoff($this->connDb);

             $this->connDb = null;
      }

      public function lastError()
      {
             if ($this->connDb === null)
                return "";

             $err = oci_error($this->connDb);
             if ($err)
	             return($err["message"]);
             return "";
      }

      public function __destruct()
      {
	     $this->Close();
      }
}
