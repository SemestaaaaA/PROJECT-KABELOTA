<?php

namespace App\Filament\Pages;

use App\Filament\Widgets;
use App\Support\Package;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Ringkasan';

    /** Header buttons: notifications and messages open as dialogs instead of taking page space. */
    private const QUICK = [
        Widgets\AdminNotificationsWidget::class,
        Widgets\InboxWidget::class,
    ];

    /** Sections in reading order: act first, then health, money, and who did what. */
    private const SECTIONS = [
        Widgets\ActionQueue::class,
        Widgets\HealthNumbers::class,
        Widgets\RevenueSummary::class,
        Widgets\AdminActivityCards::class,
    ];

    /** Supporting analytics, folded by default; lazy widgets load when the section is opened. */
    private const MORE = [
        Widgets\KabelotaStats::class,
        Widgets\RecruitmentFunnelChart::class,
        Widgets\RegistrationsChart::class,
        Widgets\ExpiringJobsTable::class,
        Widgets\TopCompaniesTable::class,
        Widgets\LocationChart::class,
        Widgets\ConcentrationChart::class,
        Widgets\JenjangChart::class,
        Widgets\DataQualityStats::class,
        Widgets\VisitorsWidget::class,
    ];

    // Sections are full width; the folded analytics keep a 2-column grid on wide screens.
    public function getColumns(): int|array
    {
        return ['default' => 1, 'xl' => 2];
    }

    public function content(Schema $schema): Schema
    {
        $grid = fn (array $widgets, int|array $columns): Grid => Grid::make($columns)
            ->schema(fn (): array => $this->getWidgetsSchemaComponents($widgets));

        $components = [
            $grid(self::QUICK, 2)->extraAttributes(['class' => 'kb-quick-row']),
            $grid(self::SECTIONS, 1)->extraAttributes(['class' => 'kb-sections']),
        ];

        if (Package::has('admin_dashboard')) {
            $components[] = Section::make('Analitik lainnya')
                ->description('Ringkasan 30 hari, corong rekrutmen, pendaftaran, lowongan akan berakhir, perusahaan teraktif, konsentrasi, jenjang, domisili, kualitas data, dan pengunjung.')
                ->icon('heroicon-o-chart-bar-square')
                ->collapsible()
                ->collapsed()
                ->schema([$grid(self::MORE, $this->getColumns())]);
        }

        return $schema->components($components);
    }
}
