<?php

declare(strict_types=1);

use Doctrine\DBAL\{Connection, ParameterType};
use Shopware\Core\Framework\Uuid\Uuid;

/** Test-only SQL load fixtures copied from one fully indexed, native DAL-created simple product. */
final class BazarakiPerformanceCloneFixture
{
    private array $columns = [];
    private array $rows = [];
    private string $seedBytes;
    private string $coverBytes;

    public function __construct(private readonly Connection $db, private readonly string $seedHex)
    {
        if ($db->fetchOne('SELECT DATABASE()') !== 'bazaraki_performance') {
            throw new RuntimeException('SQL fixture cloning requires the dedicated performance database');
        }
        $this->seedBytes = Uuid::fromHexToBytes($seedHex);
        foreach (['product', 'product_translation', 'product_category', 'product_category_tree', 'product_visibility', 'product_media', 'product_stream_mapping'] as $table) {
            $schema = $db->fetchAllAssociative('SELECT COLUMN_NAME, DATA_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=:table ORDER BY ORDINAL_POSITION', ['table' => $table]);
            foreach ($schema as $column) {
                if (!preg_match('/^[a-zA-Z0-9_]+$/D', $column['COLUMN_NAME'])) {
                    throw new RuntimeException('Unexpected native fixture column name');
                }
                if (str_contains(strtolower($column['EXTRA']), 'auto_increment') || preg_match('/(?:virtual|stored) generated/i', $column['EXTRA'])) {
                    continue;
                }
                $this->columns[$table][$column['COLUMN_NAME']] = $column['DATA_TYPE'];
            }
            if (empty($this->columns[$table])) {
                throw new RuntimeException('Expected native fixture table is missing: '.$table);
            }
            $key = $table === 'product' ? 'id' : 'product_id';
            $this->rows[$table] = $db->fetchAllAssociative('SELECT * FROM `'.$table.'` WHERE `'.$key.'`=:id', ['id' => $this->seedBytes], ['id' => ParameterType::BINARY]);
        }
        $seed = $this->rows['product'][0] ?? null;
        if (count($this->rows['product']) !== 1 || $seed === null || $seed['parent_id'] !== null || (int) $seed['child_count'] !== 0 || !is_string($seed['product_media_id']) || count($this->rows['product_media']) !== 1 || count($this->rows['product_visibility']) !== 1 || $this->rows['product_translation'] === [] || $this->rows['product_category'] === []) {
            throw new RuntimeException('Clone fixture requires one indexed simple product with one image, visibility, category and native translations');
        }
        $this->coverBytes = $seed['product_media_id'];
        if ($this->rows['product_media'][0]['id'] !== $this->coverBytes) {
            throw new RuntimeException('Native seed cover relation does not match');
        }
    }

    /** Creates at most 250 rows per native table; never represents a DAL write benchmark. */
    public function append(int $firstNumber, int $count, string $prefix): void
    {
        if ($count < 1 || $count > 250 || !preg_match('/^BZPERF-[a-f0-9]{12}-$/D', $prefix)) {
            throw new RuntimeException('Invalid SQL fixture clone batch');
        }
        $products = [];
        for ($number = $firstNumber; $number < $firstNumber + $count; ++$number) {
            $id = Uuid::randomHex();
            $products[] = ['id' => Uuid::fromHexToBytes($id), 'hex' => $id, 'cover' => Uuid::randomBytes(), 'number' => $prefix.$number, 'name' => 'Synthetic laptop sample '.str_pad((string) $number, 6, '0', STR_PAD_LEFT)];
        }
        $this->db->transactional(function () use ($products): void {
            foreach ($this->rows as $table => $seedRows) {
                $values = [];
                $parameters = [];
                $types = [];
                foreach ($products as $product) {
                    foreach ($seedRows as $seedRow) {
                        $row = [];
                        foreach ($this->columns[$table] as $column => $type) {
                            $value = $seedRow[$column];
                            // Preserve native indexed fields. Rewrite only identity references of
                            // this seed and cover, including equal-length IDs inside native blobs.
                            if (is_string($value)) {
                                $value = str_replace([$this->seedBytes, $this->seedHex, $this->coverBytes], [$product['id'], $product['hex'], $product['cover']], $value);
                            }
                            if ($column === 'id' && $table !== 'product') {
                                $value = $table === 'product_media' ? $product['cover'] : Uuid::randomBytes();
                            }
                            if ($table === 'product' && $column === 'product_number') {
                                $value = $product['number'];
                            }
                            if ($table === 'product_translation' && $column === 'name') {
                                $value = $product['name'];
                            }
                            // The native cover FK forms a cycle. Insert products first without it,
                            // create the matching media relation, then set all covers in one update.
                            if ($table === 'product' && $column === 'product_media_id') {
                                $value = null;
                            }
                            $row[] = '?';
                            $parameters[] = $value;
                            $types[] = $value === null ? ParameterType::NULL : (in_array($type, ['binary', 'varbinary', 'blob', 'mediumblob', 'longblob', 'tinyblob'], true) ? ParameterType::BINARY : ParameterType::STRING);
                        }
                        $values[] = '('.implode(',', $row).')';
                    }
                }
                if ($values !== []) {
                    $this->db->executeStatement('INSERT INTO `'.$table.'` (`'.implode('`,`', array_keys($this->columns[$table])).'`) VALUES '.implode(',', $values), $parameters, $types);
                }
            }
            $cases = [];
            $parameters = [];
            foreach ($products as $product) {
                $cases[] = 'WHEN ? THEN ?';
                $parameters[] = $product['id'];
                $parameters[] = $product['cover'];
            }
            $ids = array_column($products, 'id');
            $parameters = [...$parameters, ...$ids];
            $this->db->executeStatement('UPDATE product SET product_media_id=CASE id '.implode(' ', $cases).' END WHERE id IN ('.implode(',', array_fill(0, count($ids), '?')).')', $parameters, array_fill(0, count($parameters), ParameterType::BINARY));
        });
    }
}
