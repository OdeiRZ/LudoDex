<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Game extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'bgg_id',
        'name',
        'image_url',
        'thumbnail_url',
        'description',
        'description_es',
        'year_published',
        'min_age',
        'bgg_rank',
        'rating',
        'min_players',
        'max_players',
        'min_playtime_minutes',
        'max_playtime_minutes',
        'weight',
        'is_cooperative',
        'is_competitive',
        'has_campaign',
        'base_game_id',
    ];

    /** Quien cambia la portada a mano no da una miniatura: la de antes ya no es de esa imagen. */
    protected static function booted(): void
    {
        static::updating(function (Game $game) {
            if ($game->isDirty('image_url') && ! $game->isDirty('thumbnail_url')) {
                $game->thumbnail_url = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'is_cooperative' => 'boolean',
            'is_competitive' => 'boolean',
            'has_campaign' => 'boolean',
            'weight' => 'float',
            'rating' => 'float',
        ];
    }

    /**
     * Games with a Spanish description and a BGG id: the rows `translations:sync` exchanges
     * with production. One definition for both sides (the command and the endpoint), so
     * the filter can't drift apart.
     *
     * @param  Builder<Game>  $query
     * @return Builder<Game>
     */
    public function scopeTranslated(Builder $query): Builder
    {
        return $query->whereNotNull('bgg_id')->whereNotNull('description_es');
    }

    /** Lo que se escribe sin acento al buscar. */
    private const SIN_ACENTO = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    ];

    /**
     * Juegos cuyo nombre contiene $texto sin distinguir mayúsculas ni acentos, como los buscadores
     * de la web ("senor" encuentra "El Señor de los Anillos"). Con translate() en PostgreSQL
     * (producción), sin depender de la extensión unaccent. SQLite (pruebas y local) no lo tiene,
     * y encadenar un replace() por letra desborda su analizador: se le presta la función de PHP.
     *
     * @param  Builder<Game>  $query
     * @return Builder<Game>
     */
    public function scopeNameContains(Builder $query, string $texto): Builder
    {
        $conexion = $query->getModel()->getConnection();

        if ($conexion->getDriverName() === 'sqlite') {
            $conexion->getPdo()->sqliteCreateFunction('sin_acentos', self::sinAcentos(...), 1);
            $columna = 'sin_acentos(name)';
        } else {
            // También las mayúsculas acentuadas: según el idioma de la base, lower() las deja igual.
            $con = implode('', array_keys(self::SIN_ACENTO));
            $sin = implode('', self::SIN_ACENTO);
            $columna = "lower(translate(name, '{$con}".mb_strtoupper($con)."', '{$sin}{$sin}'))";
        }

        return $query->whereRaw(
            "{$columna} like ? escape '\\'",
            ['%'.addcslashes(self::sinAcentos($texto), '%_\\').'%'],
        );
    }

    /** Como se compara lo que se busca: en minúsculas y sin acentos. */
    public static function sinAcentos(string $texto): string
    {
        return strtr(mb_strtolower($texto), self::SIN_ACENTO);
    }

    /**
     * @return BelongsToMany<Mechanic, $this>
     */
    public function mechanics(): BelongsToMany
    {
        return $this->belongsToMany(Mechanic::class);
    }

    /**
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /**
     * @return BelongsTo<Game, $this>
     */
    public function baseGame(): BelongsTo
    {
        return $this->belongsTo(Game::class, 'base_game_id');
    }

    /**
     * @return HasMany<Game, $this>
     */
    public function expansions(): HasMany
    {
        return $this->hasMany(Game::class, 'base_game_id');
    }

    /**
     * @return HasMany<Play, $this>
     */
    public function plays(): HasMany
    {
        return $this->hasMany(Play::class);
    }

    /**
     * Shared by every BGG-sourced path that creates/updates a Game
     * (collection import, plays import's auto-created games, ...) so the
     * inference logic lives in exactly one place. Independent signals, not
     * a strict either/or: a team-based game can be both cooperative (within
     * a team) and competitive (between teams), and BGG has no direct "is
     * competitive" flag, so it's inferred as "not solo" instead of as the
     * negation of cooperative - that negation previously forced every
     * cooperative game to is_competitive = false, mislabeling
     * semi-cooperative/team games and, on a failed BGG detail fetch (empty
     * $tags), forcing is_competitive = true with no real signal either way.
     *
     * @param  list<string>  $mechanics
     * @param  list<string>  $categories
     * @return array{is_cooperative: bool, is_competitive: bool, has_campaign: bool}
     */
    public static function inferModeFromTags(array $mechanics, array $categories): array
    {
        $tags = [...$mechanics, ...$categories];

        return [
            'is_cooperative' => self::anyContains($tags, 'cooperative'),
            'is_competitive' => ! self::anyContains($tags, 'solo'),
            'has_campaign' => self::anyContains($tags, 'campaign') || self::anyContains($tags, 'legacy'),
        ];
    }

    /** @param  list<string>  $values */
    private static function anyContains(array $values, string $needle): bool
    {
        foreach ($values as $value) {
            if (str_contains(strtolower($value), $needle)) {
                return true;
            }
        }

        return false;
    }
}
