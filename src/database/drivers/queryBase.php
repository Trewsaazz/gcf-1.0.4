<?php

namespace gcf\database\drivers;

abstract class queryBase 
{
	protected dataBaseConn $dataBase;
    protected mixed $connDb = null;

	protected int $rowActual, $rows;
	protected $result = null;
	protected string $error = '';
	protected false|string|null $blobID = false;

    public array $row = [];
    public bool $assoc = false;

    public string $query = '';

    public array $params = [];

	public function __construct(dataBaseConn $db)
	{
		$this->dataBase = $db;
		$this->connDb = $db->connDb;
		$this->rowActual = $this->rows = -1;
        $db->registerQuery($this);
	}

    /**
     * @return mixed
     * @throws errorQuerySQL
     */
	abstract public function Execute() : mixed;

	abstract public function Skip();
	abstract public function NumFields();
	abstract public function Close();
	abstract public function BeginTrans();
    abstract public function Commit($idTrans);
    abstract public function Rollback($idTrans);
    abstract public function NextID($generatorID);

    // Field properties methods
    abstract public function GetFieldType($field);
    abstract public function GetFieldName($field);
    abstract public function GetFieldLength($field);
    abstract public function GetFieldRelation($field);

    // BLOB abstract methods
    abstract public function LoadFromBLOB($rowBlob);
    abstract protected function StoreBLOB($fileDescriptor);

    /**
     * Resource de conexión crudo (el que esperan ibase_query(), ibase_trans(), ...).
     * El tipo `resource` no se puede declarar en PHP, por eso el retorno es mixed.
     */
    public function GetConn() : mixed
    {
           return($this->connDb);
    }

    /**
     * Resuelve siempre el enlace actual de la conexión compartida. Así, después de
     * un reconnect(), ninguna consulta sigue usando un resource antiguo.
     */
    protected function currentConn() : mixed
    {
        // Sincronitzem la foto $this->connDb (drivers antics, GetConn()).
        return $this->connDb = $this->dataBase->connDb;
    }

    public function isBusy() : bool
    {
        return $this->hasResult();
    }

    public function hasResult() : bool
    {
        // resource (Firebird) o object (PgSql\Result a PHP >= 8.1)
        return is_resource($this->result) || is_object($this->result);
    }

    /**
     * Acepta tanto un resource como un dataBaseConn (para compatibilidad).
     */
    public function ChangeConnection(mixed $connDb) : void
    {
        $this->Close();
        if ($connDb instanceof dataBaseConn) {
            $this->dataBase->unregisterQuery($this);
            $this->dataBase = $connDb;
            $connDb->registerQuery($this);
            $connDb = $connDb->connDb;
        }
        $this->connDb = $connDb;
    }

    /**
     * Cierra los recursos de esta consulta, reconecta la conexión compartida y
     * sincroniza el enlace. Todas las consultas registradas verán el nuevo enlace.
     */
    public function reconnect() : void
    {
        $this->Close();
        $this->dataBase->Close();
        $this->dataBase->Open();
        $this->connDb = $this->currentConn();
    }

    /**
     * @param $queryStr
     * @return mixed
     * @throws errorQuerySQL
     */
	public function Query($queryStr) : mixed
	{
		$this->query = $queryStr;
		return $this->Execute();
	}
	
    public function Go($numRow) : void
    {
           if ($this->rowActual == $numRow) return;
           $this->rowActual = $numRow - 1;
           $i = 0;
	       while($i < $numRow) 
	       {
		         $i++;
                 $this->Skip();
	       }
    }

    public function Eof() : bool
    {
           return($this->rows == 0 || $this->rowActual >= $this->rows);
    }

    public function Record() : int
    {
           return $this->rowActual;
    }
	
    public function LastRecord() : int
    {
           return $this->rows;
    }

    public function LastError() : string
    {
            return $this->error;
    }

    public function StoreFileToBLOB(string $nomFitxer) : bool
    {
           if(!file_exists($nomFitxer)) 
              return false;

           $fd = fopen($nomFitxer,"r");
           $this->blobID = $this->StoreBLOB($fd);
	       fclose($fd);

           return true;
	}

    public function __toString()
    {
           return $this->query;
    }

	public function __destruct()
	{
           $this->dataBase->unregisterQuery($this);
           $this->Close();
	}

}
