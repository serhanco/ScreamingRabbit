<?php

namespace App\Filament\Resources\Projects;

use App\Filament\Concerns\ScopedToUserProjects;
use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ProjectAiQuality;
use App\Filament\Resources\Projects\Pages\ProjectAiVisibility;
use App\Filament\Resources\Projects\Pages\ProjectInsights;
use App\Filament\Resources\Projects\Pages\ProjectSegments;
use App\Filament\Resources\Projects\Pages\ProjectWordPress;
use App\Filament\Resources\Projects\RelationManagers\CrawlsRelationManager;
use App\Filament\Resources\Projects\RelationManagers\MembersRelationManager;
use App\Filament\Resources\Projects\Schemas\ProjectForm;
use App\Filament\Resources\Projects\Tables\ProjectsTable;
use App\Filament\Resources\Projects\Widgets\HealthTrend;
use App\Models\Project;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ProjectResource extends Resource
{
    use ScopedToUserProjects;

    protected static string $permission = 'settings';

    protected static string $projectColumn = 'id';

    protected static ?string $model = Project::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $modelLabel = 'Proje';

    protected static ?string $pluralModelLabel = 'Projeler';

    /** Adding and removing clients/projects is for admins; specialists only work on what is assigned to them. */
    public static function canCreate(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    /** Admins delete only what they own; the primary admin anything. */
    public static function canDelete(Model $record): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isAdmin() && ($user->isPrimary() || $record->owner_id === $user->id);
    }

    public static function getRelations(): array
    {
        return [CrawlsRelationManager::class, MembersRelationManager::class];
    }

    public static function getWidgets(): array
    {
        return [HealthTrend::class];
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->isPrimary() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return ProjectForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProjectsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProjects::route('/'),
            'create' => CreateProject::route('/create'),
            'edit' => EditProject::route('/{record}/edit'),
            'insights' => ProjectInsights::route('/{record}/firsatlar'),
            'segments' => ProjectSegments::route('/{record}/segmentler'),
            'wordpress' => ProjectWordPress::route('/{record}/wordpress'),
            'ai-quality' => ProjectAiQuality::route('/{record}/ai-kalite'),
            'ai-visibility' => ProjectAiVisibility::route('/{record}/ai-gorunurluk'),
        ];
    }
}
