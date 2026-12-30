<?php
namespace gcf\database\drivers\firebird;

use gcf\database\drivers\dataBaseConn;
use gcf\database\drivers\errorQuerySQL;
use gcf\database\drivers\errorTransSQL;
use gcf\database\drivers\queryBase;

class QuerySQL extends queryBase
{
      private bool $myEof = false;

      private array $typesDefinition = [];

      protected mixed $hndTrans = null;

      public function __construct(dataBaseConn $db)
      {
             parent::__construct($db);
      }

      final public function Eof() : bool
      {
            return($this->myEof);
      }

      public function Skip() : bool
      {
             $this->rowActual++;
             if ($this->myEof || !is_resource($this->result))
             {
                $this->myEof = true;
                $this->row = [];
                return false;
             }

             $fetchFunc = $this->assoc ? "ibase_fetch_assoc" : "ibase_fetch_row";
             $row = @$fetchFunc($this->result);

             if ($row === false)
             {
                $this->myEof = true;
                $this->row = [];
                return false;
             }

             $this->row = $row;
             return true;
      }

      /**
       * php-firebird 6.x: el resource devuelto por ibase_query() ES el statement
       * (con su cursor abierto). ibase_free_result() lo cierra y libera por
       * completo; en extensiones anteriores libera el resource de resultado.
       * No hace falta ibase_free_query(): éste sólo aplica a ibase_prepare().
       */
      private function freeResult() : void
      {
             if (is_resource($this->result))
                @ibase_free_result($this->result);

             $this->result = null;
      }

      /**
       * @return mixed resource (SELECT) | int|true (DML) en php-firebird 6.x
       * @throws errorQuerySQL
       */
      public function Execute() : mixed
      {
             $this->rows = 0;
             $this->rowActual = 0;

             // Alliberem sempre el resultat anterior abans de crear-ne un de nou.
             $this->freeResult();

             // Si existeix una transaccio iniciada, aleshores executam aquesta sentencia dins la TX
             $cnx = $this->hndTrans ?? $this->currentConn();

             if (!is_resource($cnx))
             {
                $this->error = "Firebird connection is not open";
                throw new errorQuerySQL($this->error, $this->query);
             }

            $args = $this->params;
             if ($this->blobID)
                 $args[] = $this->blobID;

             $this->result = @ibase_query($cnx, $this->query, ...$args);

             if ($this->result === false)
             {
                 $this->error = (string) $this->dataBase->lastError();
                 if ($this->error === '')
                     $this->error = "Unknown Firebird API client error";

                 // La reconnexió la decideix el caller (DatabaseConnector::reconnecta()).
                 // Aquí no podem tancar la connexió: altres QuerySQL poden tenir
                 // statements oberts que apunten al mateix enlace (6.x).
                 throw new errorQuerySQL($this->error, $this->query);
             }

             $queryKey = sha1($this->query);
             $this->typesDefinition[$queryKey] = [];

             if (preg_match("/^[ \n\r\t]*(select|SELECT)/", $this->query))
             {
                $this->myEof = false;
                $this->rowActual = -1;
                $this->Skip();
             }
             else
                $this->myEof = !is_resource($this->result);

             return $this->result;
      }

      final public function LastRecord() : int
      {
             $i = 0;
             $cnx = $this->currentConn();
             if (!is_resource($cnx))
                 return 0;

             $res = @ibase_query($cnx, $this->query, ...$this->params);
             if (!is_resource($res))
                 return 0;

             while (@ibase_fetch_row($res))
                   $i++;

             @ibase_free_result($res);
             return $i;
      }

      public function NumFields() : ?int
      {
          if (!is_resource($this->result))
              return null;

          $n = @ibase_num_fields($this->result);
          return $n === false ? null : $n;
      }

      private function GetFieldDef(string $attribute, int $num) : mixed
      {
          $queryKey = sha1($this->query);

          if (!array_key_exists($queryKey, $this->typesDefinition) ||
              !array_key_exists($num, $this->typesDefinition[$queryKey]))
          {
              if (!is_resource($this->result))
                  return null;

              $def = @ibase_field_info($this->result, $num);
              $this->typesDefinition[$queryKey][$num] = is_array($def) ? $def : [];
          }

          return $this->typesDefinition[$queryKey][$num][$attribute] ?? null;
      }

      public function GetFieldName($field)
      {
          if (!$this->hasResult())
              return null;
          return $this->GetFieldDef('name', $field);
      }

      public function GetFieldType($field)
      {
          if (!$this->hasResult())
              return null;
          return $this->GetFieldDef('type', $field);
      }

      public function GetFieldRelation($field)
      {
          if (!$this->hasResult())
              return null;
          return $this->GetFieldDef('relation', $field);
      }

      public function GetFieldAlias($field)
      {
          if (!$this->hasResult())
              return null;
          return $this->GetFieldDef('alias', $field);
      }

      public function GetFieldLength($field)
      {
          if (!$this->hasResult())
              return null;
          return $this->GetFieldDef('length', $field);
      }

      protected function StoreBLOB($fileDescriptor) : false | string
      {
             $cnx = $this->currentConn();
             if (!is_resource($cnx))
                 return false;

             return @ibase_blob_import($cnx, $fileDescriptor);
      }

      public function LoadFromBLOB($rowBlob) : string
      {
             $data = '';
             $cnx = $this->currentConn();
             if (!is_resource($cnx))
                 return $data;

             $blobHandler = @ibase_blob_open($cnx, $rowBlob);
             if (!$blobHandler)
                 return $data;

             try {
                 while (($blobData = @ibase_blob_get($blobHandler, 100)) !== false && $blobData !== '')
                       $data .= $blobData;
             } finally {
                 // El handle de blob és un recurs addicional: s'ha de tancar
                 // fins i tot si la lectura falla (6.x ho feia automàticament,
                 // les versions antigues no).
                 @ibase_blob_close($blobHandler);
             }

             return $data;
      }

      public function Commit($idTrans=null) : bool
      {
             // Si ens passen un ID de transsaccio llavors commitam aquella transaccio
             // si no, commitam la transacció d'aquest objecte (o la per defecte).
             $trans = $idTrans ?? $this->hndTrans ?? $this->currentConn();
             $this->hndTrans = null;

             if (!is_resource($trans))
                 return false;

             return (bool) @ibase_commit($trans);
      }

      public function Rollback($idTrans=null)  : bool
      {
             $trans = $idTrans ?? $this->hndTrans ?? $this->currentConn();
             $this->hndTrans = null;

             if (!is_resource($trans))
                 return false;

             return (bool) @ibase_rollback($trans);
      }

    /**
     * @return resource
     * @throws errorTransSQL
     */
      public function BeginTrans()
      {
             // Si ja hi havia una transacció oberta, la tanquem abans de crear-ne
             // una altra; si no, el seu handle es perdria sense commit/rollback.
             if (is_resource($this->hndTrans))
             {
                 @ibase_rollback($this->hndTrans);
                 $this->hndTrans = null;
             }

             $cnx = $this->currentConn();
             if (!is_resource($cnx))
                 throw new errorTransSQL("Firebird connection is not open");

             if (!($hndTrans = @ibase_trans(IBASE_CONCURRENCY, $cnx)))
                 throw new errorTransSQL((string) $this->dataBase->lastError());

             $this->hndTrans = $hndTrans;
             return $hndTrans;
      }

      public function NextID($generatorID)
      {
             // El tercer argument és obligatori en la pràctica: sense ell s'usa
             // "l'última connexió oberta", que pot ser una altra.
             $cnx = $this->currentConn();
             if (!is_resource($cnx))
                 return false;

             return @ibase_gen_id($generatorID, 1, $cnx);
      }

      public function Close() : void
      {
             $this->freeResult();

             // La transacció no es toca: es pot fer ferCommit($id) després de tanca_consulta().
             // Si ningú la referencia, l'extensió ja en fa rollback.
             $this->myEof = false;
             $this->rows = -1;
             $this->rowActual = -1;
      }

      public function isBusy() : bool
      {
             return parent::isBusy() || is_resource($this->hndTrans);
      }

      public function __destruct()
      {
             $this->Close();
             parent::__destruct();
      }
}
