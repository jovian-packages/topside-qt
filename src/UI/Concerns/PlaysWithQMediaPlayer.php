<?php

namespace Jovian\UIToolkits\Qt\UI\Concerns;

use QUrl;
use QLabel;
use QBrush;
use QColor;
use QEvent;
use QRectF;
use QSizeF;
use QTimer;
use QStyle;
use Jovian\UIToolkits\Qt\Drawing\ThemeIcon;
use QFrame;
use QSlider;
use QWidget;
use QObject;
use QHBoxLayout;
use QSizePolicy;
use QToolButton;
use QVBoxLayout;
use QAudioOutput;
use QEventFilter;
use QMediaPlayer;
use Qt\Orientation;
use QGraphicsView;
use QGraphicsScene;
use Qt\ScrollBarPolicy;
use Qt\WidgetAttribute;
use QGraphicsVideoItem;
use Surface\Contracts\Toolkits\UI\Fill;
use Surface\Contracts\Toolkits\UI\Style;

/**
 * A media widget over a QMediaPlayer. Its picture, when it has one, is a QGraphicsVideoItem, which Qt
 * paints with the rest of the window, so a scroll area clips it and widgets can lie over it.
 *
 * Qt has no controls of its own for a player, so the widget has a row of them under the picture: play
 * or pause, the place in the source, the time, and the volume.
 */
trait PlaysWithQMediaPlayer
{
    use DeletesItsWidget;

    protected QWidget $widget;

    protected QMediaPlayer $player;

    protected QAudioOutput $sound;

    protected ?QGraphicsView $picture = null;

    protected QWidget $bar;

    protected QToolButton $playButton;

    protected QSlider $place;

    protected QLabel $time;

    protected QToolButton $muteButton;

    protected QSlider $loudness;

    private ?QGraphicsScene $scene = null;

    private ?QGraphicsVideoItem $video = null;

    private ?QEventFilter $resizes = null;

    private int $naturalWidth = 0;

    private int $naturalHeight = 0;

    /** Whether the last mail said that it plays. */
    private bool $toldPlaying = false;

    /** Whether the controls are being set to what the player does, and not by a person. */
    private bool $following = false;

    /** Whether a person holds the handle of the place slider. */
    private bool $dragging = false;

    public function native(): QWidget
    {
        return $this->widget;
    }

    public function position(): float
    {
        return $this->player->position() / 1000;
    }

    public function duration(): ?float
    {
        $duration = $this->player->duration();

        return ($duration > 0) ? $duration / 1000 : null;
    }

    public function setStyle(Style $style): static
    {
        parent::setStyle($style);
        $this->holdSize();

        return $this;
    }

    /**
     * Makes the widget: the picture at its natural size, or none for a height of 0, over the controls.
     */
    protected function makePlayer(int $width, int $height): void
    {
        $this->naturalWidth = $width;
        $this->naturalHeight = $height;
        $this->widget = new QWidget();
        $layout = new QVBoxLayout($this->widget);
        $layout->setContentsMargins(0, 0, 0, 0);
        $layout->setSpacing(0);

        $this->player = new QMediaPlayer($this->widget);
        $this->sound = new QAudioOutput($this->widget);
        $this->player->setAudioOutput($this->sound);

        if ($height > 0) {
            $this->makePicture();
            $layout->addWidget($this->picture, 1);
        }

        $this->makeBar();
        $layout->addWidget($this->bar);
        $this->bar->setVisible(false);
        $this->holdSize();

        QObject::connect($this->player, 'playbackStateChanged(QMediaPlayer::PlaybackState)', fn () => $this->look());
        QObject::connect($this->player, 'mediaStatusChanged(QMediaPlayer::MediaStatus)', fn () => $this->look());
        QObject::connect($this->player, 'positionChanged(qint64)', fn () => $this->follow());
        QObject::connect($this->player, 'durationChanged(qint64)', fn () => $this->follow());
        QObject::connect($this->player, 'errorOccurred(QMediaPlayer::Error,QString)', function (int $error, string $message): void {
            $this->broke($message);
        });
    }

    protected function applySource(?string $source): void
    {
        $this->letGo();

        if (!is_null($source)) {
            $remote = preg_match('#^[a-z][a-z0-9+.-]*://#i', $source) === 1;

            if (!$this->player->isAvailable()) {
                $this->failed('Qt has no media backend to play with.');
            } elseif (!$remote && !is_file($source)) {
                $this->failed("There is no file [{$source}].");
            } else {
                $this->player->setSource($remote ? new QUrl($source) : QUrl::fromLocalFile(realpath($source)));
                // A stopped player shows nothing; a paused one shows its first picture.
                $this->player->pause();
            }
        }
    }

    protected function applyPlay(): void
    {
        $this->player->play();
    }

    protected function applyPause(): void
    {
        if (!$this->failed && ($this->player->playbackState() === QMediaPlayer\PlaybackState::PLAYING)) {
            $this->player->pause();
        }
    }

    protected function applySeek(float $seconds): void
    {
        $this->player->setPosition((int) round($seconds * 1000));
    }

    protected function applyControls(bool $controls): void
    {
        $this->bar->setVisible($controls);
        $this->holdSize();
    }

    protected function applyVolume(float $volume): void
    {
        $this->sound->setVolume($volume);
        $this->follow();
    }

    protected function applyMuted(bool $muted): void
    {
        $this->sound->setMuted($muted);
        $this->follow();
    }

    protected function applyLoop(bool $loop): void
    {
        $this->player->setLoops($loop ? QMediaPlayer::INFINITE_LOOPS : 1);
    }

    protected function applyEnabled(bool $enabled): void
    {
        $this->widget->setEnabled($enabled);
    }

    protected function destroyNative(): void
    {
        $this->letGo();
        $this->player->setVideoOutput(null);
        $this->player->setAudioOutput(null);
        $this->deleteWidget($this->widget);
    }

    /**
     * Holds the widget at its natural size unless its style gives it another. An axis that fills may be
     * any size.
     */
    private function holdSize(): void
    {
        $style = $this->style();
        $fill = $style->fill;
        $height = $this->naturalHeight + ($this->controls ? $this->bar->sizeHint()->height() : 0);
        $width = (($fill === Fill::BOTH) || ($fill === Fill::HORIZONTAL)) ? 0 : $this->naturalWidth;
        $height = (($fill === Fill::BOTH) || ($fill === Fill::VERTICAL)) ? 0 : $height;
        $width = ($style->minSize?->width ?? 0) ?: min($width, ($style->maxSize?->width ?? 0) ?: $width);
        $height = ($style->minSize?->height ?? 0) ?: min($height, ($style->maxSize?->height ?? 0) ?: $height);

        $this->widget->setMinimumSize((int) $width, (int) $height);
    }

    private function makePicture(): void
    {
        $this->scene = new QGraphicsScene($this->widget);
        $this->video = new QGraphicsVideoItem();
        $this->scene->addItem($this->video);

        $this->picture = new QGraphicsView($this->widget);
        $this->picture->setFrameShape(QFrame\Shape::NO_FRAME);
        $this->picture->setHorizontalScrollBarPolicy(ScrollBarPolicy::ALWAYS_OFF);
        $this->picture->setVerticalScrollBarPolicy(ScrollBarPolicy::ALWAYS_OFF);
        $this->picture->setBackgroundBrush(new QBrush(new QColor(0, 0, 0)));
        $this->picture->setSizePolicy(QSizePolicy\Policy::IGNORED, QSizePolicy\Policy::IGNORED);
        // Clicks and the wheel belong to what the picture is in.
        $this->picture->setAttribute(WidgetAttribute::TRANSPARENT_FOR_MOUSE_EVENTS);
        $this->picture->setScene($this->scene);

        $this->resizes = new QEventFilter(function ($watched, QEvent $event): bool {
            if ($event->type() === QEvent\Type::RESIZE) {
                $this->fitPicture();
            }

            return false;
        });
        $this->picture->installEventFilter($this->resizes);
        $this->player->setVideoOutput($this->video);
    }

    private function fitPicture(): void
    {
        $width = (float) $this->picture->width();
        $height = (float) $this->picture->height();

        $this->scene->setSceneRect(new QRectF(0.0, 0.0, $width, $height));
        $this->video->setSize(new QSizeF($width, $height));
    }

    private function makeBar(): void
    {
        $this->bar = new QWidget($this->widget);
        $row = new QHBoxLayout($this->bar);
        $row->setContentsMargins(6, 4, 6, 4);
        $row->setSpacing(6);

        $this->playButton = new QToolButton($this->bar);
        $this->playButton->setAutoRaise(true);
        $this->place = new QSlider(Orientation::HORIZONTAL, $this->bar);
        $this->place->setRange(0, 0);
        $this->place->setPageStep(5000);
        $this->time = new QLabel('', $this->bar);
        $this->muteButton = new QToolButton($this->bar);
        $this->muteButton->setAutoRaise(true);
        $this->loudness = new QSlider(Orientation::HORIZONTAL, $this->bar);
        $this->loudness->setRange(0, 100);
        $this->loudness->setFixedSize(60, $this->loudness->sizeHint()->height());

        $row->addWidget($this->playButton);
        $row->addWidget($this->place, 1);
        $row->addWidget($this->time);
        $row->addWidget($this->muteButton);
        $row->addWidget($this->loudness);
        $this->follow();

        QObject::connect($this->playButton, 'clicked(bool)', function (): void {
            $this->isPlaying() ? $this->pause() : $this->play();
        });
        QObject::connect($this->muteButton, 'clicked(bool)', fn () => $this->setMuted(!$this->muted));
        QObject::connect($this->place, 'sliderPressed()', function (): void {
            $this->dragging = true;
        });
        QObject::connect($this->place, 'sliderReleased()', function (): void {
            $this->dragging = false;
        });
        QObject::connect($this->place, 'valueChanged(int)', function (int $milliseconds): void {
            if (!$this->following) {
                $this->seek($milliseconds / 1000);
            }
        });
        QObject::connect($this->loudness, 'valueChanged(int)', function (int $percent): void {
            if (!$this->following) {
                $this->setVolume($percent / 100);
            }
        });
    }

    /**
     * Sets the controls to what the player does.
     */
    private function follow(): void
    {
        $this->following = true;

        try {
            $style = $this->bar->style();
            // The desktop theme's own media icons in the bar's text colour, else the style's.
            $ink = ThemeIcon::ink(\QPalette\ColorRole::WINDOW_TEXT);
            $this->playButton->setIcon(ThemeIcon::named($this->toldPlaying ? 'media-playback-pause-symbolic' : 'media-playback-start-symbolic', $ink) ?? $style->standardIcon(
                $this->toldPlaying ? QStyle\StandardPixmap::MEDIA_PAUSE : QStyle\StandardPixmap::MEDIA_PLAY,
            ));
            $this->muteButton->setIcon(ThemeIcon::named($this->muted ? 'audio-volume-muted-symbolic' : 'audio-volume-high-symbolic', $ink) ?? $style->standardIcon(
                $this->muted ? QStyle\StandardPixmap::MEDIA_VOLUME_MUTED : QStyle\StandardPixmap::MEDIA_VOLUME,
            ));
            $this->loudness->setValue((int) round($this->volume * 100));
            $this->place->setRange(0, max(0, $this->player->duration()));

            if (!$this->dragging) {
                $this->place->setValue($this->player->position());
            }

            $this->time->setText($this->clock($this->player->position()).' / '.$this->clock($this->player->duration()));
        } finally {
            $this->following = false;
        }
    }

    private function clock(int $milliseconds): string
    {
        $seconds = intdiv(max(0, $milliseconds), 1000);

        return ($seconds >= 3600)
            ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    private function letGo(): void
    {
        $this->toldPlaying = false;
        $this->player->stop();
        $this->player->setSource(new QUrl(''));
        $this->toldPlaying = false;
        $this->follow();
    }

    /**
     * Posts what the player does now, when it is not what was last told.
     */
    private function look(): void
    {
        $doing = $this->player->playbackState();

        if (!$this->failed) {
            if (!$this->toldPlaying && ($doing === QMediaPlayer\PlaybackState::PLAYING)) {
                $this->toldPlaying = true;
                $this->startedPlaying();
            } elseif ($this->toldPlaying && ($doing === QMediaPlayer\PlaybackState::PAUSED)) {
                $this->toldPlaying = false;
                $this->paused();
            } elseif ($this->toldPlaying && ($doing === QMediaPlayer\PlaybackState::STOPPED)
                && ($this->player->mediaStatus() === QMediaPlayer\MediaStatus::END_OF_MEDIA)) {
                $this->finished();
            }
        }

        $this->follow();
    }

    /**
     * Qt loops by itself when it was told to before it began to play. Told later, its FFmpeg backend still
     * stops at the end, and is started again once it is done telling of it.
     */
    private function finished(): void
    {
        if ($this->loop) {
            QTimer::singleShot(0, function (): void {
                if ($this->loop && $this->toldPlaying
                    && ($this->player->mediaStatus() === QMediaPlayer\MediaStatus::END_OF_MEDIA)) {
                    $this->player->play();
                }
            });
        } else {
            $this->toldPlaying = false;
            $this->ended();
        }
    }

    private function broke(string $message): void
    {
        if (!$this->failed && !is_null($this->source)) {
            $this->toldPlaying = false;
            $this->failed($message ?: "[{$this->source}] could not be played.");
            $this->follow();
        }
    }
}
