<?php

namespace Jovian\UIToolkits\Qt\UI;

use Jovian\UIToolkits\Qt\UI\Concerns\DeletesItsWidget;
use QTreeWidget;
use QTreeWidgetItem;
use Surface\Toolkits\UI\TKTree;
use Surface\Contracts\Toolkits\UI\TreeNode;

class QtTree extends TKTree
{
    use DeletesItsWidget;

    protected QTreeWidget $widget;

    /** @var array<string, QTreeWidgetItem> */
    protected array $items = [];

    public function native(): QTreeWidget { return $this->widget; }

    protected function bootstrapNative(): void
    {
        $this->widget = new QTreeWidget();
        \QObject::connect($this->widget, 'itemSelectionChanged()', function (): void {
            $current = $this->widget->currentItem();
            if (!is_null($current)) {
                foreach ($this->items as $id => $item) {
                    if ($item === $current) {
                        $this->nodeSelected($id);

                        return;
                    }
                }
            }
        });
        $this->applyNodes($this->nodes);
    }

    protected function applyNodes(array $nodes): void
    {
        $this->widget->clear();
        $this->items = [];
        foreach ($nodes as $node) {
            $item = $this->buildItem($node);
            $this->widget->addTopLevelItem($item);
            $item->setExpanded($node->expanded);
        }
    }

    private function buildItem(TreeNode $node): QTreeWidgetItem
    {
        $item = new QTreeWidgetItem();
        $item->setText(0, $node->label);
        $this->items[$node->id] = $item;
        foreach ($node->children as $child) {
            $childItem = $this->buildItem($child);
            $item->addChild($childItem);
            $childItem->setExpanded($child->expanded);
        }

        return $item;
    }

    protected function applySelected(?string $id): void
    {
        if (is_null($id) || !isset($this->items[$id])) {
            $this->widget->clearSelection();
        } else {
            $this->widget->setCurrentItem($this->items[$id]);
        }
    }

    protected function applyVisible(bool $visible): void { $this->widget->setVisible($visible); }
    protected function applyEnabled(bool $enabled): void { $this->widget->setEnabled($enabled); }
    protected function destroyNative(): void { $this->deleteWidget($this->widget); }
}
