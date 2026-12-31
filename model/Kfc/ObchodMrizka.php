<?php

declare(strict_types=1);

namespace Gamecon\Kfc;

/**
 * For Doctrine entity equivalent @see \App\Entity\ShopGrid
 *
 * @method static ObchodMrizka|null zId($id, bool $zCache = false)
 * @method static ObchodMrizka[] zVsech(bool $zCache = false)
 */
class ObchodMrizka extends \DbObject
{
    protected static $tabulka = 'obchod_mrizky';
    protected static $pk      = 'id';

    // TODO: mohlo by být součástí DbObject
    public static function novy($array = null)
    {
        $sloupce = ['id' => null, 'text' => null];
        // klíče jsou názvy sloupců, tělo požadavku může přinést cokoli
        dbInsertUpdate(static::$tabulka, array_replace($sloupce, array_intersect_key($array ?? [], $sloupce)));
        $id = empty($array['id'])
            ? dbInsertId()
            : $array['id'];
        return static::zId($id);
    }

    public function id($val = null): int
    {
        return (int)($this->getSetR('id', $val));
    }

    public function text($val = null): string
    {
        return $this->getSetR('text', $val) ?: "";
    }
}
