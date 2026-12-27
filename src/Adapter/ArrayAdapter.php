<?php

namespace Adamski\Bundle\FetchTableBundle\Adapter;

use Adamski\Bundle\FetchTableBundle\Column\AbstractColumn;
use Adamski\Bundle\FetchTableBundle\Model\Query;
use Adamski\Bundle\FetchTableBundle\Model\Result;
use Adamski\Bundle\FetchTableBundle\Model\Sort\Direction;
use Adamski\Bundle\FetchTableBundle\Transformer\TransformerInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ArrayAdapter extends AbstractAdapter {
    protected function validateConfig(OptionsResolver $resolver): void {
        $resolver->define("data")->allowedTypes("array")->required();
    }

    public function fetchData(Query $query, TransformerInterface $transformer, array $columns, array $config): Result {
        $data = $this->config["data"];

        // Filtering
        if (null !== ($filters = $query->getFilters()) && count($filters) > 0) {
            $result = $data;

            foreach ($filters as $filter) {
                if (array_any($columns, fn(AbstractColumn $column, string $name) => $name === $filter->getColumnName() && $column->getConfig("[filterable]"))) {

                    $result = array_filter($result, function ($item) use ($filter) {
                        return $this->isEqual($item[$filter->getColumnName()] ?? null, $filter->getValue());
                    });

                }
            }

            $data = $result;
        }

        // Searching
        // Search is ignored when none of the columns is searchable
        $isSearchable = array_any($columns, fn(AbstractColumn $column) => true === $column->getConfig("[searchable]"));

        if ($isSearchable && null !== ($searchContent = $query->getSearchQuery())) {
            $result = [];

            /** @var AbstractColumn $column */
            foreach ($columns as $name => $column) {
                if (true === $column->getConfig("[searchable]")) {
                    $columnResult = array_filter($data, function ($item) use ($name, $searchContent) {
                        return false !== stripos($item[$name] ?? "", $searchContent);
                    });

                    $result = array_merge($result, array_keys($columnResult));
                }
            }

            // Remove duplicates and keep only the keys that are present in the result
            // https://www.php.net/manual/en/function.array-intersect-key.php
            $data = array_intersect_key($data, array_flip(array_unique($result)));
        }

        // Sorting
        if (null !== ($sort = $query->getSort())) {
            $sortColumnName = $sort->getColumn();

            /** @var AbstractColumn $sortColumn */
            if (null !== ($sortColumn = $columns[$sortColumnName] ?? null)) {
                if (true === $sortColumn->getConfig("[sortable]")) {
                    usort($data, function ($a, $b) use ($sort) {
                        $aValue = $a[$sort->getColumn()] ?? null;
                        $bValue = $b[$sort->getColumn()] ?? null;

                        // Spaceship operator
                        // https://wiki.php.net/rfc/combined-comparison-operator
                        return $sort->getDirection() === Direction::ASC ? $aValue <=> $bValue : $bValue <=> $aValue;
                    });
                } else {
                    throw new \RuntimeException("Column '$sortColumnName' is not sortable");
                }
            } else {
                throw new \RuntimeException("Column '$sortColumnName' does not exist");
            }
        }

        // Pagination
        if (null !== ($pagination = $query->getPagination())) {
            $total = count($data);
            $pages = ceil($total / $pagination->getSize());
            $data = array_slice($data, ($pagination->getPage() - 1) * $pagination->getSize(), $pagination->getSize());

            return new Result()
                ->setPage($pagination->getPage())
                ->setPageSize($pagination->getSize())
                ->setTotalPages($pages)
                ->setData($transformer->transform($data, $columns))
                ->setTotalRecords($total);
        }

        return new Result()
            ->setData($transformer->transform($data, $columns))
            ->setTotalRecords(count($data));
    }

    /**
     * Compare the value of the item with the value of the filter.
     * Filter values are sent by the browser as strings, so scalar values are compared as strings.
     *
     * @param mixed $itemValue
     * @param mixed $filterValue
     * @return bool
     */
    private function isEqual(mixed $itemValue, mixed $filterValue): bool {
        if (is_scalar($itemValue) && is_scalar($filterValue)) {
            return (string)$itemValue === (string)$filterValue;
        }

        return $itemValue === $filterValue;
    }
}
