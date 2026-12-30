<?php
namespace gcf\database\drivers;

/**
 * Class dataBaseConn
 */
abstract class dataBaseConn implements DBConnection
{
    /**
     * @var string Connection string properties
     */
    protected string $cadConn;

    /**
     * @var string Driver identification string
     */
    protected string $drvId;

    /**
     * @var mixed Driver resource connection
     * Pública por compatibilidad: queryBase y código de usuario existente
     * acceden directamente a $connDb.
     */
    public mixed $connDb = null;

    /**
     * Consultas que están usando esta conexión. Se mantienen con WeakMap para no
     * alargar la vida de los objetos SQLQuery/queryBase innecesariamente.
     *
     * @var ?\WeakMap<queryBase,true>
     */
    private ?\WeakMap $queries = null;

    abstract public function Open() : void;
    abstract public function Close();
    abstract public function lastError();

    public function registerQuery(queryBase $query) : void
    {
        if ($this->queries === null)
            $this->queries = new \WeakMap();

        $this->queries[$query] = true;
    }

    public function unregisterQuery(queryBase $query) : void
    {
        $this->queries?->offsetUnset($query);
    }

    /**
     * Hi ha algun cursor o transacció oberta? Reconnectar els perdria sense avisar.
     */
    public function isBusy() : bool
    {
        foreach ($this->queries ?? [] as $query => $_)
            if ($query->isBusy())
                return true;
        return false;
    }

    public function isOpen() : bool
    {
        return $this->connDb !== null &&
               (is_resource($this->connDb) || is_object($this->connDb));
    }

    /**
     * Antes de cerrar/detachar la conexión hay que soltar los statements abiertos:
     * en php-firebird 6.x el recurso de ibase_query() es el statement y sigue
     * apuntando a la conexión although ésta se cierre.
     */
    protected function closeQueries() : void
    {
        foreach ($this->queries ?? [] as $query => $_) {
            $query->Close();
        }
    }

    public function __destruct()
    {
        $this->Close();
    }
}
