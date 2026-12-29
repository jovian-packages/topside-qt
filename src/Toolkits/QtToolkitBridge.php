<?php

namespace Jovian\UIToolkits\Qt\Toolkits;

use QWidget;
use Surface\Toolkits\ToolkitLibraryConnectionBridge;
use Surface\Contracts\Toolkits\Menus\NativeMenuBar;
use Surface\Contracts\Toolkits\UI\TKRow;
use Surface\Contracts\Toolkits\UI\TKFlow;
use Surface\Contracts\Toolkits\UI\TKGrid;
use Surface\Contracts\Toolkits\UI\TKLink;
use Surface\Contracts\Toolkits\UI\TKTree;
use Surface\Contracts\Toolkits\UI\TKFixed;
use Surface\Contracts\Toolkits\UI\TKImage;
use Surface\Contracts\Toolkits\UI\TKAudio;
use Surface\Contracts\Toolkits\UI\TKLabel;
use Surface\Contracts\Toolkits\UI\TKTable;
use Surface\Contracts\Toolkits\UI\TKVideo;
use Surface\Contracts\Toolkits\UI\TKSpacer;
use Surface\Contracts\Toolkits\UI\TKButton;
use Surface\Contracts\Toolkits\UI\TKCanvas;
use Surface\Contracts\Toolkits\UI\TKColumn;
use Surface\Contracts\Toolkits\UI\TKSlider;
use Surface\Contracts\Toolkits\UI\TKToggle;
use Surface\Contracts\Toolkits\UI\TKOverlay;
use Surface\Contracts\Toolkits\UI\TKSpinner;
use Surface\Contracts\Toolkits\UI\TKTabView;
use Surface\Contracts\Toolkits\UI\TKWebView;
use Surface\Contracts\Toolkits\UI\TKCheckbox;
use Surface\Contracts\Toolkits\UI\TKComboBox;
use Surface\Contracts\Toolkits\UI\TKDropdown;
use Surface\Contracts\Toolkits\UI\TKListView;
use Surface\Contracts\Toolkits\UI\TKTextArea;
use Surface\Contracts\Toolkits\UI\TKSeparator;
use Surface\Contracts\Toolkits\UI\TKSplitView;
use Surface\Contracts\Toolkits\UI\TKTextInput;
use Surface\Contracts\Toolkits\UI\TKDatepicker;
use Surface\Contracts\Toolkits\UI\TKScrollView;
use Surface\Contracts\Toolkits\UI\TKProgressBar;
use Surface\Contracts\Toolkits\UI\TKRadioGroup;
use Surface\Contracts\Toolkits\UI\TKScrollBar;
use Surface\Contracts\Toolkits\UI\TKToggleButton;
use Surface\Contracts\Toolkits\UI\TKCollectionView;
use Surface\Contracts\Toolkits\UI\TKSegmentedControl;
use Surface\Contracts\Windowing\MixedFunctionWindow;
use Jovian\UIToolkits\Qt\Menus\QtMenuBar;
use Jovian\UIToolkits\Qt\UI\QtRow;
use Jovian\UIToolkits\Qt\UI\QtFlow;
use Jovian\UIToolkits\Qt\UI\QtGrid;
use Jovian\UIToolkits\Qt\UI\QtLink;
use Jovian\UIToolkits\Qt\UI\QtTree;
use Jovian\UIToolkits\Qt\UI\QtAudio;
use Jovian\UIToolkits\Qt\UI\QtFixed;
use Jovian\UIToolkits\Qt\UI\QtImage;
use Jovian\UIToolkits\Qt\UI\QtLabel;
use Jovian\UIToolkits\Qt\UI\QtTable;
use Jovian\UIToolkits\Qt\UI\QtVideo;
use Jovian\UIToolkits\Qt\UI\QtSpacer;
use Jovian\UIToolkits\Qt\UI\QtButton;
use Jovian\UIToolkits\Qt\UI\QtCanvas;
use Jovian\UIToolkits\Qt\UI\QtColumn;
use Jovian\UIToolkits\Qt\UI\QtSlider;
use Jovian\UIToolkits\Qt\UI\QtToggle;
use Jovian\UIToolkits\Qt\UI\QtOverlay;
use Jovian\UIToolkits\Qt\UI\QtSpinner;
use Jovian\UIToolkits\Qt\UI\QtTabView;
use Jovian\UIToolkits\Qt\UI\QtWebView;
use Jovian\UIToolkits\Qt\UI\QtCheckbox;
use Jovian\UIToolkits\Qt\UI\QtComboBox;
use Jovian\UIToolkits\Qt\UI\QtDropdown;
use Jovian\UIToolkits\Qt\UI\QtListView;
use Jovian\UIToolkits\Qt\UI\QtTextArea;
use Jovian\UIToolkits\Qt\UI\QtSeparator;
use Jovian\UIToolkits\Qt\UI\QtSplitView;
use Jovian\UIToolkits\Qt\UI\QtTextInput;
use Jovian\UIToolkits\Qt\UI\QtDatepicker;
use Jovian\UIToolkits\Qt\UI\QtScrollView;
use Jovian\UIToolkits\Qt\UI\QtProgressBar;
use Jovian\UIToolkits\Qt\UI\QtRadioGroup;
use Jovian\UIToolkits\Qt\UI\QtScrollBar;
use Jovian\UIToolkits\Qt\UI\QtToggleButton;
use Jovian\UIToolkits\Qt\UI\QtCollectionView;
use Jovian\UIToolkits\Qt\UI\QtSegmentedControl;

class QtToolkitBridge extends ToolkitLibraryConnectionBridge
{
    public function toolkit(): string
    {
        return 'qt';
    }

    public function makeMenuBar(?MixedFunctionWindow $window = null): ?NativeMenuBar
    {
        $native = $window?->nativeWindow();

        return new QtMenuBar($native instanceof QWidget ? $native : null, $this->menuCoordinator->isMac());
    }

    protected function wireAPILibrary(): void
    {
        $this->api = new QtToolkitAPI($this->app['config']['ui-toolkits.libraries.qt.stylesheet']);
    }

    protected function registerPrimitives(): void
    {
        $this->registerPrimitive(TKColumn::class, QtColumn::class)
            ->registerPrimitive(TKRow::class, QtRow::class)
            ->registerPrimitive(TKLabel::class, QtLabel::class)
            ->registerPrimitive(TKButton::class, QtButton::class)
            ->registerPrimitive(TKTextInput::class, QtTextInput::class)
            ->registerPrimitive(TKTextArea::class, QtTextArea::class)
            ->registerPrimitive(TKCheckbox::class, QtCheckbox::class)
            ->registerPrimitive(TKToggle::class, QtToggle::class)
            ->registerPrimitive(TKToggleButton::class, QtToggleButton::class)
            ->registerPrimitive(TKSegmentedControl::class, QtSegmentedControl::class)
            ->registerPrimitive(TKDropdown::class, QtDropdown::class)
            ->registerPrimitive(TKComboBox::class, QtComboBox::class)
            ->registerPrimitive(TKDatepicker::class, QtDatepicker::class)
            ->registerPrimitive(TKSlider::class, QtSlider::class)
            ->registerPrimitive(TKRadioGroup::class, QtRadioGroup::class)
            ->registerPrimitive(TKScrollBar::class, QtScrollBar::class)
            ->registerPrimitive(TKProgressBar::class, QtProgressBar::class)
            ->registerPrimitive(TKSpinner::class, QtSpinner::class)
            ->registerPrimitive(TKSeparator::class, QtSeparator::class)
            ->registerPrimitive(TKLink::class, QtLink::class)
            ->registerPrimitive(TKImage::class, QtImage::class)
            ->registerPrimitive(TKScrollView::class, QtScrollView::class)
            ->registerPrimitive(TKSplitView::class, QtSplitView::class)
            ->registerPrimitive(TKTabView::class, QtTabView::class)
            ->registerPrimitive(TKGrid::class, QtGrid::class)
            ->registerPrimitive(TKFlow::class, QtFlow::class)
            ->registerPrimitive(TKFixed::class, QtFixed::class)
            ->registerPrimitive(TKOverlay::class, QtOverlay::class)
            ->registerPrimitive(TKListView::class, QtListView::class)
            ->registerPrimitive(TKCollectionView::class, QtCollectionView::class)
            ->registerPrimitive(TKTable::class, QtTable::class)
            ->registerPrimitive(TKTree::class, QtTree::class)
            ->registerPrimitive(TKWebView::class, QtWebView::class)
            ->registerPrimitive(TKSpacer::class, QtSpacer::class)
            ->registerPrimitive(TKCanvas::class, QtCanvas::class)
            ->registerPrimitive(TKVideo::class, QtVideo::class)
            ->registerPrimitive(TKAudio::class, QtAudio::class);
    }
}
