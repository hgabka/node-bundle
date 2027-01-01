# hgabka/node-bundle

CMS-mag Symfonyhoz és Sonata Adminhoz: hierarchikus oldalfa (node-ok), nyelvenkénti oldalfordítások, verziókezelés (publikus/draft verziók), időzített publikálás, jogosultságok (ACL), és a nyelv- és slug-alapú URL-ek kiszolgálása. A Kunstmaan NodeBundle koncepcióján alapul. Az oldalak tartalmát jellemzően a [`hgabka/pagepart-bundle`](https://github.com/hgabka/pagepart-bundle) oldalrészei adják.

## Alapfogalmak

| Entitás | Tábla | Szerep |
|---|---|---|
| `Node` | `hg_node_nodes` | az oldalfa egy csomópontja (nested set: `lft`/`lvl`/`rgt`), nyelvfüggetlen: `ref_entity_name` (az oldal-entitás osztálya), `internal_name`, `hidden_from_nav`, `deleted` |
| `NodeTranslation` | `hg_node_node_translations` | a node egy nyelvi változata: `lang`, `online`, `title`, `slug`, `url`, `weight`, időbélyegek, a publikus verzióra mutat |
| `NodeVersion` | `hg_node_node_versions` | egy verzió (`type`: public / draft), `ref_id` + `ref_entity_name` az oldal-entitásra mutat |
| `NodeVersionLock` | | szerkesztési zár (egyszerre egy szerkesztő) |
| `QueuedNodeTranslationAction` | | időzített publikálás / levétel |
| *az alkalmazás oldal-entitásai* | pl. `app_home_pages` | a tényleges tartalom – `AbstractPage`-ből származnak |

Egy oldal = egy **page entitás** (a projektben definiálod), amit a bundle `NodeVersion`-ön keresztül köt egy `NodeTranslation`-höz.

## Telepítés

```bash
composer require hgabka/node-bundle
```

```php
// config/bundles.php
Hgabka\NodeBundle\HgabkaNodeBundle::class => ['all' => true],
```

Függőségek: `hgabka/utils-bundle`, `hgabka/pagepart-bundle`, `hgabka/seo-bundle`, `symfony-cmf/routing-bundle`. A bundle `prepend`-del beállítja a `cmf_routing`-ot (`replace_symfony_router: true`, a `router.default` prioritása 100), és a compiler pass a `router` aliast a `cmf_routing.router`-re állítja – így a `SlugRouter` az oldal-URL-eket tudja illeszteni és generálni.

Routing:

```yaml
# config/routes.yaml
hgabka_node:
    resource: '@HgabkaNodeBundle/Resources/config/routing.yaml'
```

(Útvonalak: `/cms/nodes/…`, `/cms/nodewidgets/…`, `/cms/url-replace/…`.)

A kezdeti ACL beállításhoz: `bin/console hgabka:init:acl`.

### Repók

A hgabka csomagok nem szerepelnek a Packagiten, ezért a projekt `composer.json`-jában fel kell venni a repóikat (a függőségek saját `repositories` mezőjét a Composer nem olvassa). A repók nyilvánosak, az `https` url-ekhez nem kell SSH kulcs. Aki GitHub SSH kulccsal dolgozik, használhatja a `git@github.com:hgabka/<név>.git` url-eket is. Kulcs nélkül az anonim GitHub API kérés-limit (60/óra) miatt a Composer előbb-utóbb tokent kérhet.

```json
"repositories": [
    {"type": "vcs", "url": "https://github.com/hgabka/utils-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/doctrine-translatable.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/doctrine-translatable-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/acl-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/security-acl.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/media-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/pagepart-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/seo-bundle.git"},
    {"type": "vcs", "url": "https://github.com/hgabka/node-bundle.git"}
]
```

## Konfiguráció

```yaml
# config/packages/hgabka_node.yaml
hgabka_node:
    show_add_homepage: true          # főoldal hozzáadása gomb a node-fán
    user_entity_class: App\Entity\User
    publish_later_stepping: 15       # percenkénti lépésköz az időzített publikálásnál
    unpublish_later_stepping: 15
    lock:
        enabled: false               # szerkesztési zár (NodeVersionLock)
        check_interval: 15           # másodperc
        threshold: 35
    route:
        pattern:
            default: '/{url}'        # nyelvenként is megadható: {hu: '/{url}', en: '/en/{url}'}
        strategy: prefix_except_default
    pages:                           # oldaltípusok metaadatai (opcionális), az oldal osztályának nevével kulcsolva
        App\Entity\Pages\HomePage:
            name: Főoldal                # kötelező; alapból az osztály rövid neve
            is_homepage: true
            indexable: true
            structure_node: false
            icon: ~
            hidden_from_tree: ~
            search_type: ~
            allowed_children: []
```

## Oldaltípus létrehozása

```php
use Hgabka\NodeBundle\Entity\AbstractPage;
use Hgabka\NodeBundle\Entity\HomePageInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_home_pages')]
class HomePage extends AbstractPage implements HasPageTemplateInterface, HomePageInterface
{
    public function getDefaultAdminType(): string
    {
        return HomePageAdminType::class;        // az oldal szerkesztő űrlapja
    }

    public function getPossibleChildTypes(): array
    {
        return [
            ['name' => 'Tartalmi oldal', 'class' => ContentPage::class],
            ['name' => 'Link', 'class' => LinkPage::class],
        ];
    }
}
```

Az `AbstractPage` adja az `id`, `title`, `pageTitle` mezőket; kötelező interfészek: `PageInterface` → `HasNodeInterface` (`getTitle`, `getParent`, `getDefaultAdminType`, `getPossibleChildTypes`, `isStructureNode`). A főoldal `HomePageInterface`-t valósít meg.

További alap- és jelölő interfészek / ősök:

- `AbstractFolderPage` – csak szerkezeti (mappa) oldal, nincs saját URL-tartalma (`isStructureNode()`)
- `Pages\LinkPage` – átirányító oldal külső vagy belső URL-re (`remoteUrl`, `opensInNewWindow`)
- `AbstractControllerAction` + `Controller\SlugActionInterface::getControllerAction()` – az oldalt egy tetszőleges controller action rendereli
- `HideFromNodeTreeInterface` – nem jelenik meg a node-fában; `HiddenFromNavInterface` – nem kerül a navigációba

### Oldaltípus váza: `make:hgabka:page`

Ha a projektben van `symfony/maker-bundle` (fejlesztői függőség) és a `hgabka/pagepart-bundle` ^8.12, a makerrel nem kell kézzel másolni az oldaltípus fájljait:

```bash
bin/console make:hgabka:page Product
bin/console make:hgabka:page ProjectList --kind=content --field=summary:text:translate --field=thumbnail:media --parent='App\Entity\Pages\HomePage'
```

A név a „Page” nélkül értendő (`Product`; a `product` és a `ProductPage` is jó). Három fajtája van (`--kind`, kérdezi, ha nem adod meg):

- `content` (alapértelmezett): pagepart-os oldal (`HasPageTemplateInterface`), saját mezőkkel is,
- `simple`: saját mezők és egy sablon, ami megjeleníti őket, pagepart nélkül,
- `folder`: csak a fában tartja a többit (`AbstractFolderPage`), sablon nélkül.

A mezők megadása és kikérdezése ugyanaz, mint a `make:hgabka:pagepart` parancsnál: `név:típus[:required][:translate]` (típusok: `string`, `text`, `wysiwyg`, `integer`, `boolean`, `decimal`, `datetime`, `url`, `media`). Létrehozza:

- `src/Entity/Pages/<Név>Page.php` (a tábla `app_<név>_pages`, a `--table-prefix` állítja; `#[HttpCache]`-sel, ha a HTTP cache bundle megvan, a `--no-http-cache` kikapcsolja),
- `src/Form/Pages/<Név>PageAdminType.php`: a `PageAdminType` kiterjesztése a mezőkkel (a címkék kulcsa `page.<név>.<mező>`),
- `templates/Pages/<Név>Page/view.html.twig` (és `content` fajtánál `pagetemplate.html.twig`, a `render_pageparts()`-szal),
- `content` fajtánál `config/pagetemplates/<név>page.yml`: egy `main` régióval (a `--pagepart-config` állítja, ez a pagepart-konfiguráció és a régió neve; ha nincs `config/pageparts/<név>.yml`, a maker szól).

Meglévő fájlt nem ír felül, és meglévő osztályhoz sem nyúl. Egyetlen kézi lépés marad: az új típust fel kell venni annak az oldalnak a `getPossibleChildTypes()`-ébe, amely alatt létrehozható (a maker kiírja a beteendő sort, `--parent`-tel azt is, melyik fájlba), és a migráció (`make:migration`). A pagepart-hoz lásd a pagepart-bundle `make:hgabka:pagepart` parancsát.

## Demo tartalom: `hgabka:demo:load` és `hgabka:demo:clean`

A projekt saját oldaltípusaiból mintatartalmat készít teszteléshez és bemutatóhoz: oldalakat minden nyelven, kitöltött mezőkkel, pagepartokkal a régióikban és képekkel. A projekt-specifikus, kézzel írt seed parancsokat nem váltja ki, de egy új projekten azonnal látszik vele, hogyan néz ki egy típus kitöltve.

```bash
bin/console hgabka:demo:load --list                          # a projekt oldaltípusai és hogy mi lehet alattuk
bin/console hgabka:demo:load --pages="App\Entity\Pages\ContentPage:10" --dry-run
bin/console hgabka:demo:load --pages="App\Entity\Pages\ContentPage:10,App\Entity\Pages\NewsPage:5" --parent=news --seed=42
bin/console hgabka:demo:clean --run=<a futás neve>           # vagy az összes demo tartalom: kapcsoló nélkül
```

| Kapcsoló | Jelentés |
| --- | --- |
| `--pages` | az oldaltípusok és darabszámuk: `Osztály:db,Osztály:db` (db nélkül 1) |
| `--parent` | az oldal id-ja vagy belső neve, amely alá kerülnek (alapból a `homepage`). A szülő `getPossibleChildTypes()`-ét ellenőrzi |
| `--locales` | a nyelvek (alapból minden engedélyezett) |
| `--parts` | hány pagepart kerül egy régióba: `2` vagy `1-3` (alapból `1-3`) |
| `--seed` | ugyanaz a seed ugyanazt a tartalmat adja (a címek, a mezők, a pagepartok típusa és száma) |
| `--run` | a futás neve (alapból dátum és véletlen rész); a `clean --run` ezt törli |
| `--offline` | az oldalak offline maradnak |
| `--creator` | a létrehozó felhasználó neve (alapból `admin`) |
| `--ignore-child-types` | nem ellenőrzi, hogy a szülő engedi-e a típust |
| `--no-media` | nincs kép a média-mezőkben |
| `--dry-run` | kiírja, mit készítene, nem ír |
| `--force` | prod környezetben is fusson (alapból elutasítja) |

**Hogyan tölti ki a mezőket.** A Doctrine-mapping típusából és a mező nevéből: a `title`/`name` néhány szó, az `email` cím, az `url`/`link` útvonal, a `phone` telefonszám, a `body`/`content`/`html` mezők HTML, a többi `text` sima szöveg, a számok, dátumok, logikai és enum mezők értelmes értéket kapnak. A `json`, tömb és egyéb egyedi típusokat nem találja ki. A `Media` kapcsolatokhoz kép kerül (lásd lent), más entitásra mutató kapcsolathoz egy már meglévő rekord (ha van), a gyűjtemények üresek maradnak. A bundle alaposztályainak mezőit (`title`, `pageTitle`, ...) a generátor állítja be, nem a véletlen. A nyelvenként más a szöveg (magyar és angol szólista, más nyelvnél angol).

**A pageparts.** Az oldal `getPagePartAdminConfigurations()` régióihoz tartozó konfigurációból veszi, melyik pagepart típus kerülhet oda, és véletlenszerűen választ.

**Képek.** A média-mezőkhöz a `demo-media` nevű média mappába (az `imageroot` alá) 3 egyszerű, GD-vel rajzolt képet készít (nincs letöltés), és ezeket használja újra; ha nincs GD, a média-mezők üresek maradnak.

**Jelölés és törlés.** Az oldalak belső neve `demo-<futás>-<sorszám>`. A `hgabka:demo:clean` pontosan az ilyen belső nevű oldalakat (és az alattuk lévőket, akkor is, ha azokat másik futás tette ide) törli. Nem „töröltnek jelöli”, ahogy az admin, hanem valóban eltávolítja, a CMS táblái között ugyanis nincs kaszkád: a pageparts és hivatkozásaik, az oldalsablon-beállítás, a SEO, a verziók, a fordítások, a zárak, az ACL és a node-ok kerülnek sorra, a levelektől a gyökér felé, egy tranzakcióban. Kapcsoló nélkül a demo képeket (fájl, sor, fordítás) és a `demo-media` mappát is törli, így az adatbázis és a feltöltött fájlok pontosan úgy maradnak, ahogy a demo előtt voltak (a médiafa sorrendje is). `--run`-nál a képek maradnak, a következő futás újra használja őket.

**Mire jó.** Kipróbálni, hogyan néz ki egy új oldaltípus vagy pagepart; valósághű adat a smoke teszteknek és a headless API szerződés-tesztjeihez; teljesítmény-mérés (`--pages=...:500`).

**Amit nem csinál.** A pagepartok gyűjtemény-mezői (pl. egy lista elemei) üresek maradnak; a kötelező, más entitásra mutató kapcsolat nélkül, ha nincs mire mutatnia, az adatbázis hibát adhat: ilyenkor a futás megáll, és a `hgabka:demo:clean` eltávolítja, ami addig elkészült. Prodban nem fut `--force` nélkül.

## Saját fülek az oldalszerkesztőben

Egy oldaltípus a `PageTabInterface` megvalósításával saját füleket kaphat a node szerkesztőben, például ha az oldalnak sok saját mezője van, és nem akarod mindet a „Tartalom” fülre tenni. Konfiguráció és szolgáltatás-regisztráció nem kell.

**1. Az oldal** felsorolja a füleit:

```php
use Hgabka\NodeBundle\Entity\PageTabInterface;
use Hgabka\NodeBundle\ValueObject\PageTab;

class ContentPage extends AbstractPage implements PageTabInterface
{
    #[ORM\Column(type: 'string', nullable: true)]
    private ?string $heroTitle = null;

    // getter, setter

    public function getTabs(): iterable
    {
        yield new PageTab('hero', 'app.tab.hero', HeroTabAdminType::class, 1);
    }
}
```

**2. A fül form típusa** az oldal mezőit szerkeszti. A `data_class` kötelező, enélkül a szerkesztő 500-as hibát ad (`Cannot read index ... ArrayAccess`):

```php
class HeroTabAdminType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('heroTitle', TextType::class, ['required' => false, 'label' => 'app.form.hero_title']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ContentPage::class]);
    }
}
```

**3. Új mező esetén** migráció kell, mint bármelyik entitásmezőnél.

A `PageTab` paraméterei:

| Paraméter | Jelentés |
| --- | --- |
| `internalName` | az al-űrlap neve, a szerkesztőben egyedinek kell lennie |
| `title` | a fül címe (fordítási kulcs vagy szöveg) |
| `formTypeClass` | a fül form típusa |
| `position` | a fül sorszáma (0 az első); elhagyva a sor végére kerül |

Tudnivalók:

- A belső név nem egyezhet a szerkesztő más űrlapjaiéval (`main`, `node`, `menunodetranslation`, `menunode`, `seo`, ...) vagy egy másik saját fülével, különben `LogicException`.
- Egy mező csak egy fülön szerepeljen: ha a „Tartalom” fül (`getDefaultAdminType()`) is szerkeszti, a két érték felülírja egymást.
- A mezők az oldal entitáson vannak, így nyelvenként és verziónként (vázlat, publikus) külön értékük van, mint az oldal többi mezőjének.

## Egyéb kiegészítések

### Saját ikon az oldalfában

A `TreeIconInterface` megvalósításával az oldaltípus maga adja meg az ikonját az admin fájában:

```php
use Hgabka\NodeBundle\Entity\TreeIconInterface;

class ContactPage extends AbstractPage implements TreeIconInterface
{
    public function getIcon(): string
    {
        return 'fa fa-envelope';
    }
}
```

Két oldaltípusnak alapból van ikonja: az `AbstractFolderPage` leszármazottai mappát (`fa fa-folder-o`), a `LinkPage` linket (`fa fa-link`) kap; a `getIcon()` felülírásával ez lecserélhető. Az offline link oldalt a fában a szürke felirat jelöli.

Ikont a konfigurációban is lehet adni (`pages.<osztály>.icon`), az erősebb, mint az interfész. Az ikon típushoz tartozik, nem egyes oldalakhoz: a `getIcon()` egy üres példányon fut, ezért ne függjön az oldal adataitól. A konfigurálatlan mappák és offline oldalak a megszokott ikont kapják. Az ikonhoz `hgabka/utils-bundle` ^8.11 kell (korábban a mappák és offline oldalak ikonja nem jelent meg).

### Oldalsáv elrejtése a szerkesztőben

Ha egy oldal szerkesztéséhez a teljes szélesség kell (széles űrlapok, sok pagepart), az oldal valósítsa meg a `HideSidebarInNodeEditInterface`-t. A szerkesztő ilyenkor nem jeleníti meg az oldalfát, az űrlap kitölti a helyét. Az interfésznek nincs metódusa:

```php
use Hgabka\NodeBundle\Entity\HideSidebarInNodeEditInterface;

class LandingPage extends AbstractPage implements HideSidebarInNodeEditInterface
{
}
```

A többi oldalra a morzsamenü „vissza a listához” linkjével lehet lépni.

### Node panel a Symfony toolbarban

Ahol a web profiler be van kapcsolva (jellemzően `dev`), a toolbaron „Node” panel jelenik meg a node fából kiszolgált oldalakon: node azonosító, cím, nyelv, online állapot, oldaltípus, belső név és „Edit page” link a szerkesztőre. Beállítani nem kell.

## Verzió-összehasonlítás

Az oldalszerkesztő „Verziók” ablakában az „Összehasonlítás” link a kiválasztott verziót veti össze a jelenlegivel (a piszkozat és a publikus közül az utoljára módosítottal). A két verzió mindig időrendben áll: a törölt a régebbiben volt, az új az újabban. A két verzió az előnézet útvonalán renderelődik, az eredmény az oldal saját kinézetével jelenik meg:

- a törölt rész piros (áthúzva), az új zöld; a megváltozott kinézetű blokk (pl. más osztály) sárga pontozott keretet kap;
- a blokkokat először párosítja, a szöveget szóról szóra veti össze; a formázás, a link címe és a kép cseréje is eltérés;
- a verziónként más pagepart-azonosítók (`id`, `data-*`, `aria-*`, `#...` hivatkozások számai), a scriptek és a rejtett mezők nem számítanak;
- az áthelyezett rész töröltként és újként látszik; egy nagyon hosszú (kb. 1200 szónál hosszabb), elején és végén is átírt szövegrész egészében cserének;
- az eredményben a JavaScript nem fut: a csak JS-sel megjelenő tartalom rejtve maradhat;
- ami nem jelenik meg az oldalon, a keret alatti mezőlistában látszik: az oldal mezői (menücím, oldalcím, a projekt saját mezői és kapcsolatai), a SEO és a közösségi adatok, a pagepartok időzítése; a mezők neve az admin űrlapé;
- a slug és a node beállításai (pl. menüből elrejtés) nem verziózottak, ezért nem hasonlíthatók össze.

Az oldalnak csak a tartalmi része kerül összevetésre:

```yaml
hgabka_node:
    version_compare:
        content_selector: 'main'   # CSS szelektor; ha nincs találat, a teljes body
```

Jogosultság: az oldal szerkesztési joga. Headless frontend (`api.preview_url`) mellett csak a mezőlista látszik.

## Kiszolgálás (slug routing)

A `Router\SlugRouter` a `/{url}` mintára (és nyelv-prefixre) illeszt, majd a `Controller\SlugController::slug()` megkeresi a `NodeTranslation`-t, ellenőrzi a jogosultságot (`SlugSecurityEvent`), betölti a verziót (előnézeti módban a `version` paraméter egy `NodeVersion` id-t jelöl), és az oldal `service()` metódusát hívja (`PageInterface::service`), vagy a `SlugActionInterface` szerinti controller actiont. Eseményei: `PRE_SLUG_ACTION`, `POST_SLUG_ACTION`, `SLUG_SECURITY`.

Az URL-ek a node-ok slug-jaiból épülnek; módosításuk után: `bin/console hgabka:nodes:updateurls`. A `Helper\URLHelper`, `Form\Type\URLChooserType` link-választóhoz, a `replace_url` Twig szűrő (`Twig\UrlReplaceTwigExtension`) a szövegekben lévő belső hivatkozásokat cseréli valódi URL-re: `[NT123]` vagy `[hu:NT123]` (node translation id), `[M123]` (média).

## Twig

| Függvény | Leírás |
|---|---|
| `get_node_for(page)`, `get_node_translation_for(page)`, `get_page_by_node_translation()` | node / fordítás / oldal lekérése |
| `get_node_by_internal_name()`, `get_url_by_internal_name()`, `get_path_by_internal_name()` | internal_name alapján |
| `get_url_by_node()`, `get_path_by_node()`, `get_url_by_node_translation()`, `get_path_by_node_translation()`, `get_url_by_page()`, `get_path_by_page()` | URL-ek |
| `get_node_menu(locale, node, includeOffline, includeHiddenFromNav)` | navigáció (`Helper\NodeMenu`: `getTopNodes`, `getChildren`, `getSiblings`, `getBreadCrumb`, `getCurrent`, …) |
| `get_children_by_node_id()`, `get_children_by_root_node()`, `get_node_trans_by_node_id()` | gyerekek |
| `get_page_title()`, `get_tree_path_for_page()`, `get_tree_path_for_node()` | címek, útvonal |
| `is_structure_node()`, `get_possible_child_types()`, `get_homepage_types()` | admin segédek |

## Események

A `Event\Events` konstansai (`hgabka_node.*`): `ADD_NODE`, `PRE_PUBLISH`/`POST_PUBLISH`, `PRE_UNPUBLISH`/`POST_UNPUBLISH`, `PRE_DELETE`/`POST_DELETE`, `PRE_PERSIST`/`POST_PERSIST`, `REVERT`, `ADAPT_FORM`, `CREATE_PUBLIC_VERSION`, `CREATE_DRAFT_VERSION`, `COPY_PAGE_TRANSLATION`, `RECOPY_PAGE_TRANSLATION`, `ADD_EMPTY_PAGE_TRANSLATION`, `CONFIGURE_ACTION_MENU`, `CONFIGURE_SUB_ACTION_MENU`, `SLUG_SECURITY`, `PRE_SLUG_ACTION`, `POST_SLUG_ACTION`. Az eseményosztályok: `NodeEvent`, `SlugEvent`, `SlugSecurityEvent`, `AdaptFormEvent`, stb.

## Audit napló

Alapból ki van kapcsolva. Bekapcsolva az oldalakon végzett műveletek a `hgabka/logger-bundle` (`^8.12`) akció-naplójába (`hg_logger_log_action`) kerülnek:

```yaml
# config/packages/hgabka_node.yaml
hgabka_node:
    audit_log: true
```

- Naplózott műveletek: új oldal, új nyelvi változat, (újra)másolás másik nyelvről, mentés, átrendezés (egy sor), korábbi verzió visszaállítása, publikálás, visszavonás, törlés. Az automatikusan készülő verziók nem.
- A bejegyzés objektuma a `Node`, a POST adat nem kerül bele (a tartalmat a verziók őrzik).
- Az, hogy melyik környezetben ír, a logger beállítása: `hgabka_logger.action_logger.enabled` (alapból csak `prod`).
- A régi sorok törlése: `hgabka_logger.retention.action`.

## Parancsok

| Parancs | Leírás |
|---|---|
| `hgabka:nodes:cron` | az időzített műveletek (publikálás/levétel) futtatása – cron-ból futtasd |
| `hgabka:nodes:updateurls` | az összes fordítás URL-jének újraszámolása |
| `hgabka:nodes:fix-timestamps` | a node fordítások időbélyegeinek javítása |
| `hgabka:nodes:convertsequencenumbertoweight` | régi sequence number → `weight` átalakítás |
| `hgabka:init:acl` | alap ACL inicializálás |

## Admin

`Admin\NodeAdmin` (Sonata), `AdminList\NodeAdminListConfigurator` + `NodeSearchFilterType`, `Controller\NodeAdminController` (publikálás, draft, verzió-visszaállítás, másolás, törlés), `Helper\Menu\PageMenuAdaptor` (az oldalfa az admin menüben), `Helper\FormWidgets\PermissionsFormWidget` (oldalankénti jogosultságok).

## Headless JSON API

Csak olvasható és opt-in: az útvonalakat a kívánt prefixszel kell importálni.

```yaml
hgabka_node_api:
    resource: '@HgabkaNodeBundle/Resources/config/routing_api.yaml'
    prefix: /api/v1
```

| Végpont | Válasz |
| --- | --- |
| `GET /locales` | `{default, enabled, strategy}` |
| `GET /pages/{locale}/{slug}` | `{type, locale, id, title, url, translations, page, seo, parts, canonical, jsonLd}` (üres slug = főoldal) |
| `GET /menu/{locale}` | a látható oldalfa |
| `GET /nodes` | minden engedélyezett nyelv minden online oldala (`generateStaticParams()`, sitemap) |
| `GET /nodes/{id}/children/{locale}` | egy oldal látható, online gyerekoldalai: szűrhető, rendezhető, lapozható lista |
| `GET /openapi.json` | az API OpenAPI 3.1 leírása (kódgeneráláshoz, dokumentációhoz) |

Csak az online, nem törölt oldalak jönnek vissza, amelyeket a névtelen felhasználó megtekinthet (VIEW). A nem engedélyezett nyelv, az ismeretlen
slug és az offline oldal JSON 404. A válaszok publikusak, sütimentesek és ETag-gel validálhatók (`hgabka_node.api.cache_max_age`,
alapértelmezetten 300 mp). A kérés nyelve az URL nyelvére áll be. A `parts` a pagepart-bundle `PagePartSerializer`-éből jön; az oldaltípus-specifikus
mezőket a `page` kulcsba egy `PageNormalizerInterface` (autoconfigure, `hgabka_node.page_normalizer` tag) teszi, a teljes választ pedig a
`PageNormalizeEvent` módosíthatja.

### Canonical, hreflang, JSON-LD

A `canonical` az oldal teljes címe, a `jsonLd` a schema.org adat (seo-bundle, ugyanaz, mint a `render_json_ld()`), amit a frontend egy `<script type="application/ld+json">` elembe tesz. A szövegeket szerkesztők írják, ezért a `<` jelet escape-elni kell: `JSON.stringify(jsonLd).replace(/</g, '\\u003c')`. A hreflang linkek a `translations` mezőből (csak az online fordítások) állíthatók elő. Előnézetben mindkét mező `null`.

A címek a frontendre mutatnak, ha meg van adva; a logó és a képek továbbra is erről a szerverről jönnek. Az útvonalak a Symfony oldaléval azonosak (nyelvi prefix a `route.strategy` szerint); ha a frontend mást használ, a `PageNormalizeEvent` átírhatja.

```yaml
hgabka_node:
    api:
        frontend_url: 'https://pelda.hu'   # üresen: ez az oldal
```

### A többi bundle végpontjai

A JSON hibaválasz és a sütik eltávolítása minden `hgabka_<bundle>_api_` nevű útvonalra érvényes (8.24), az OpenAPI leírás pedig a GET mellett az író műveleteket is tartalmazza. Saját végpontok: settings (átirányítások, publikus beállítások), search, menu, simple-content, translator, media, email (hírlevél), taxonomy; mindegyik a saját README-jében.

### OpenAPI leírás

A `GET /openapi.json` a ténylegesen importált végpontokat írja le, a valós prefixszel. TypeScript típusok például: `npx openapi-typescript https://pelda.hu/api/v1/openapi.json -o api.d.ts`. Más bundle vagy a projekt saját végpontokat egy `Api\OpenApi\OpenApiProviderInterface`-t megvalósító, `hgabka_node.openapi_provider` taggel ellátott szolgáltatással ad hozzá. A `{slug}` tartalmazhat `/` jelet, ezt az OpenAPI nem tudja kifejezni: a generált kliensben ne kódolja `%2F`-re.

### Gyerekoldalak listája

A `GET /nodes/{id}/children/{locale}` az `id` oldal online, a névtelen felhasználó által megtekinthető gyerekeit adja, pl. egy hírlista cikkeit: `{locale, parent, total, limit, offset, items}`. Egy elem: `{id, type, locale, title, url, created, updated}`. Hiányzó, törölt, offline vagy nem látható szülő, illetve nem engedélyezett nyelv 404.

| Paraméter | Jelentés |
| --- | --- |
| `type` | oldaltípus(ok) vesszővel, pl. `news_page,event_page` (a típus a `page` osztály neve snake_case-ben, mint a `/pages` válaszban) |
| `sort` | `weight` (az oldalfa sorrendje, alapérték), `title`, `created`, `updated`; `-` előtaggal fordított, pl. `-created` |
| `limit` | 1–100, alapértelmezetten 20 |
| `offset` | hanyadik elemtől, alapértelmezetten 0 |
| `expand=page` | minden elemhez hozzáadja az oldaltípus-specifikus `page` kulcsot (a `PageNormalizerInterface` kimenetét), pl. összefoglalót és képet a listához |

A legfelső szintű oldalak a főoldal gyerekei: a főoldal `id`-ját a `GET /pages/{locale}/` (üres slug) adja, így a frontendnek nem kell előre ismernie. Érvénytelen paraméter JSON 400. A `title` szerinti rendezés az `intl` kiterjesztéssel a nyelv szabályai szerint történik (a magyar „Á” az „A” mellett, nem a „Z” után); nélküle kis- és nagybetűre érzéketlen bájtsorrend. A `total` a szűrés után, a lapozás előtti darabszám. A lista a hozzáférést és az online állapotot PHP-ban szűri, ezért az offset-alapú lapozás a több száz gyerekű oldalakig javasolt.

### Szerződés-teszt

Az API JSON-ja szerződés a frontendekkel: a `tests/Api/ApiContractTest.php` a válaszokat (`locales`, `page`, `children`, hiba) a `tests/Api/snapshots/*.json` fájlokkal veti össze (a kulcsok sorrendje nem számít, az értékek típusa igen). Ha a teszt elbukik, az API alakja változott. Új mező hozzáadása rendben van, mező törlése vagy átnevezése törés (új API verzió kell). Szándékos változás után a fájlokat újra kell generálni és a változással együtt commitolni:

```bash
UPDATE_SNAPSHOTS=1 vendor/bin/phpunit tests/Api/ApiContractTest.php
```

### Előnézet a headless frontendhez

A `GET /pages/{locale}/{slug}?preview=<token>` a vázlatot vagy az offline oldalt adja vissza, `private, no-store` fejlécekkel (a válaszban `preview: true`). A token egyetlen oldal egyetlen verziójára szól, lejár, és `kernel.secret`-tel van aláírva, tehát a frontend bárhonnan továbbadhatja az API-nak (a host nem számít bele). Hibás, lejárt, másik oldalra szóló token vagy nem létező verzió ugyanaz a 404.

```php
$token = $previewLink->generateToken($nodeTranslation, 3600, $draftVersionId); // null verzió: a publikus
```

Hogy a szerkesztő az admin „Előnézet” gombjáról és a megosztható linkből a frontendre jusson, add meg a frontend címét. A `{token}`, `{locale}` és `{slug}` helyére kerül a megfelelő érték:

```yaml
hgabka_node:
    api:
        preview_url: 'https://pelda.hu/preview?token={token}&locale={locale}&slug={slug}'
```

Üresen a Symfony oldal aláírt előnézete nyílik meg, mint eddig.

## Fordítás oldal másolásakor

A `Helper\CopyTranslation\CopyTranslationProviderInterface` implementációi (autokonfigurációval regisztrálódnak) lehetőségeket kínálnak az oldal másik nyelvből másolásához (pl. gépi fordítás: `hgabka/auto-translation-bundle`). Az admin minden lehetőséget megmutat a sima másolás mellett (a le nem fordított oldal képernyőjén linkként, a „Másik nyelvről másolás” ablakban választóként), a választott kulcs a másoló műveletekhez a `translate` kéréspárameterként kerül, a fordítást pedig az, aki a lehetőséget kínálta, a `COPY_PAGE_TRANSLATION` és `RECOPY_PAGE_TRANSLATION` eseményen végzi. Ha nincs implementáció, semmi nem változik. A sablonokban a `node_copy_translation_options()` Twig függvény adja a lehetőségeket.

## Tesztek

A `require-dev` tartalmazza a szükséges csomagokat, a hgabka bundle-ök repóit a `composer.json` `repositories` szekciója adja, így a bundle önmagában is telepíthető és tesztelhető (a `git@github.com:...` url-ekhez SSH kulcs kell, kulcs nélkül cseréld őket `https://github.com/...`-ra):

```bash
composer install
vendor/bin/phpunit
```

## 8.2.0: `\DateTimeImmutable` (nem visszafelé kompatibilis)

A Doctrine DBAL 4.6 elavultnak jelölte a módosítható `datetime` típust, ezért a mezők `datetime_immutable` típusúak lettek (az SQL oszloptípus ugyanaz, migráció nem kell). A getter `\DateTimeImmutable`-t ad, a setter ilyet vár:

- `Entity\NodeTranslation`, `Entity\NodeVersion`: `getCreated()`/`setCreated()`, `getUpdated()`/`setUpdated()`;
- `Entity\NodeVersionLock`: `getCreatedAt()`/`setCreatedAt()`;
- `Entity\QueuedNodeTranslationAction`: `getDate()`/`setDate()`;
- `Helper\NodeAdmin\NodeAdminPublisher::publishLater()` és `unPublishLater()` a dátumot `\DateTimeImmutable`-ként várja;
- `Repository\NodeVersionRepository::createNodeVersionFor()` `$created` paramétere `\DateTimeImmutable`.

A `hgabka/utils-bundle` és a `hgabka/pagepart-bundle` minimum verziója `^8.2`.

## 8.3.0: visszatérési típusok (a bővíthető osztályokban is)

- A korábban típus nélküli metódusok kb. kétharmada natív visszatérési típust kapott, a bővített osztályokban is (pl. `NodeManager`, `NodeMenu`, `NodeMenuItem`, `NodeRepository`, `NodeTranslationRepository`, `NodeTwigExtension`). **Aki ezek valamelyikét örökli és felülírja, annak a felülírt metódusnak is kompatibilis visszatérési típust kell adnia.** A hgabka projektekben (portfolio, bap-sf8, autowallis-sf8, tranzit-sf8, sf8scratch) nincs ilyen felülírás.
- A típusok a docblockokból jönnek, de csak ahol a PHPStan (9-es szint, Doctrine-bővítménnyel) nem talált ellentmondást a kóddal. Ahol a kód `null`-t vagy `false`-t is adhat, a típus ezt tükrözi: `NodeManager::getNodeFor()`, `getNodeTranslationFor()`, `getNodeTranslationByNodeId()`, `NodeMenu::getNodeBySlug()`, `NodeMenuItem::getUrl()`, `getSlug()`, `getPage()`, `getChildOfClass()`, `NodeRepository::getRootNodeFor()`, `NodeTranslationRepository::getBestMatchForUrl()`, `ActionsMenuBuilder::getActiveNodeVersion()`, `NodeTwigExtension::getNodeFor()`, `getPathByNode()`, `getNodeTranslationByNodeId()` nullable (`?T`), `NodeMenu::getPreviousSibling()` `NodeMenuItem|false`.
- Eltávolítva: `Helper\Routing\DynamicUrlMatcher` (halott kód, a Symfony 8-on nem is töltődött be, sehol nem volt használva).

## 8.3.3: típusos felülírók

A `hgabka/utils-bundle` 8.4.0 az interfészein és az absztrakt osztályain visszatérési típust ír elő; a bundle felülírói (`AbstractAdminListConfigurator` leszármazottak, `PermissionsFormWidget`, `NodeAdminListConfigurator` stb.) mostantól ugyanezeket a típusokat adják (`canEdit(): bool`, `getListTitle(): ?string`, `persist(): void`, `setIdentifier(): static`). A típusok a régebbi utils-szal is kompatibilisek.

## 8.4.0: PHP 8.4 és típusos property-k

- Minimum PHP 8.4.
- Az osztályok property-i natív típust kaptak (ahol a kód ezt megengedi), a konstruktorban csak értékül adott paraméterek konstruktor-promóciót.
- BC: ha egy osztály felülír egy ilyen property-t, a felülíró deklarációnak ugyanazt a típust kell viselnie (a PHP property-típusok invariánsak). Minimum `hgabka/utils-bundle` ^8.5.

## 8.5.0: natív típusok a visszatérési értékeken, paramétereken, property-ken

- Újabb natív visszatérési típusok (a kódból, PHPStan-nal levezetve), paramétertípusok (a nem felülírt metódusokon) és property-típusok.
- BC: ha egy osztály felülír egy ilyen metódust vagy property-t, a deklarációnak kompatibilisnek kell lennie (a property-típusok invariánsak). Minimum `hgabka/utils-bundle` ^8.6.
- A `symfony-cmf/routing-bundle` már nem kell: a bundle saját `ChainRouter`-t ad (`router` alias), a `router` taggel jelölt service-eket priority szerint fűzi fel (a `router.default` 100, a `jms_i18n_routing.router` 200). A projektekben a `config/packages/cmf_routing.yaml` és a `CmfRoutingBundle` a `config/bundles.php`-ból törölhető; a `SlugRouter` nem valósítja meg a CMF `VersatileGeneratorInterface`-t.

## 8.6.0: paramétertípusok az öröklési családokon

- A bundle-ek belső felülírási családjainak paraméterei egyszerre kaptak natív típust (a tagok docblockjából), néhány metódus visszatérési típusa is (`LayoutVarInterface::getValue(): ?string`, `getI18nPrefix(): string`).
- BC: a felülíró osztályok paraméterei nem lehetnek szűkebbek a szülőnél. Minimum `hgabka/utils-bundle` ^8.7.

## 8.7.0: típusos osztálykonstansok és további típusok

- Minden literális értékű osztálykonstans natív típust kapott (`public const string X = ...`, PHP 8.3+).
- További visszatérési, paraméter- és property-típusok (PHPStan-nal levezetve, a docblockokból és az alapértékekből).
- BC: ha egy osztály felülír egy típusos konstanst, a típusnak egyeznie vagy szűkebbnek kell lennie; a felülíró metódusok paramétere nem lehet szűkebb a szülőnél. Minimum `hgabka/utils-bundle` ^8.8.

## 8.8.0: további típusok, hibajavítások

- `NodeMenu::getParent()` mostantól `?NodeMenuItem`-et ad (eddig a `Node` entitást, ami a `NodeMenuItem::getParent()` hívásakor TypeError volt).
- `getNodeTranslationByNodeIdQueryBuilder(): ?NodeTranslation`; `array_any` a `getActive()`-ben.
- BC: lásd a fentieket; a felülíró metódusok paramétere nem lehet szűkebb a szülőnél. Minimum `hgabka/utils-bundle` ^8.9.

## 8.8.1

- `PagesConfiguration::getSearchType()` nem létező osztálynévnél sem hibázik (a `ClassLookup::getClass()` objektumot vár). Minimum: `hgabka/utils-bundle` ^8.9.1.
- Több szolgáltatásosztály `readonly class` lett.

## 8.9.4

- Új: oldal duplikálása az aloldalaival (`PageCloningHelper`, `duplicateWithChildrenAction`, gomb és modál). Bekapcsolás: `show_duplicate_with_children: true` (alapból `false`); a `DuplicateSubPageInterface`-t megvalósító oldal kimaradhat a másolásból; `PreNodeDuplicateEvent` / `PostNodeDuplicateEvent` esemény minden node-nál.
- Új: javított URL választó (`improved_url_chooser: true`, alapból `false`): külön beviteli mező belső oldalnak, külső URL-nek és e-mail címnek, a külső URL-t (`ValidExternalUrl`) és az e-mailt a választott típusnál ellenőrzi; új `InternalURLSelectorType` és `URLTypeType`. A klasszikus választó változatlan.
- Javítás: az URL választó oldalválasztó modálja 500-at adott (`SimpleTreeView::addItem()` nem fogadott `null` szülőt).
- A `symfony/form` és a `symfony/expression-language` függőségként deklarálva. Minimum: `hgabka/utils-bundle`, `hgabka/pagepart-bundle`, `hgabka/seo-bundle` ^8.9.4.

## 8.10.0

- Kódkarbantartás: PHPStan 5-7. szint hibamentes, a duplikált kód közös ősosztályokba és metódusokba került (`AbstractCopyPageTranslationNodeEvent`, `NodeAdminPublisher::queueAction`, `SlugRouter::buildRouteParameters`), importok, `new` zárójelek nélkül.

## 8.10.1

- Javítás: az admin menü (`PageMenuAdaptor`) a node lista oldalon (nincs `id` paraméter) 500-as hibát dobott.

## 8.11.0

- Új: `PageTabInterface` – az oldal saját füleket kaphat a node szerkesztőben (a KunstmaanNodeBundle alapján), lásd a „Saját fülek az oldalszerkesztőben” részt.
- Új: `TreeIconInterface` (egyedi ikon az oldalfában), `HideSidebarInNodeEditInterface` (szerkesztő oldalfa nélkül) és Node panel a Symfony toolbarban, lásd az „Egyéb kiegészítések” részt.
- Minimum `hgabka/utils-bundle` ^8.11.0.

## 8.11.1

- Új: az `URLChooserType` `node_locale` opciója: az oldalválasztó modál ennek a nyelvnek az oldalfáját mutatja (pl. egy angol menü szerkesztésekor az angol oldalakat), a CMS saját nyelve nem változik. A modál `locale` query paramétert fogad; ha a modálban nyelvet váltanak, az felülírja.

## 8.11.2

- Új: a javított URL választó külső mezője elfogadja a telefonszám-hivatkozást is (`tel:+36702781506`; számjegyek, szóköz, `.`, `-`, zárójel), így telefonszám is rakható pl. a menübe.

## 8.11.3

- Új: telefonszám típus a javított URL választóban (`URLChooserType::PHONE`, `choice_phone`): a típus-legördülőben az e-mail mellett jelenik meg, a számot ellenőrzi, és `tel:+36702781506` formában tárolja (a szóköz, pont, kötőjel és zárójel kimarad). A klasszikus választó változatlan. A `link_types` opcióval szűkíthető. Új fordítási kulcsok: `hg_node.form.urlchooser_phone`, `hg_node.validation.phone` (`validators` domain).

## 8.11.4

- A publikus oldalak nem nyúlnak a sessionhöz a tartalmi nyelv miatt (`NodeLocaleListener`), így a válaszuk cache-elhető; a választott nyelv az adminban és az előnézetben a régi módon működik.

## 8.12.0

- Új: ha egy publikus oldal URL-je változik (új slug vagy áthelyezés, az aloldalaké is), a régi cím 301-es átirányítást kap a `settings-bundle` `Redirect` listájában. A láncok összevonódnak, és ha a címen újra élő oldal van, az automatikus átirányítás törlődik. A kézzel felvett vagy szerkesztett átirányításokhoz nem nyúl. Kikapcsolás: `hgabka_node.auto_redirect: false`.
- Ehhez `hgabka/settings-bundle` ^8.13.0 kell (új `automatic` oszlop: migráció szükséges); a csomag nélkül nem történik semmi, régebbi verziója pedig composer ütközés.

## 8.12.1

- **Biztonsági javítás:** az előnézet (`/preview/...`) eddig bejelentkezés nélkül bárkinek megnyílt (offline oldalak és piszkozatok is), a `version` paraméterrel pedig bármelyik oldal bármelyik verziója. Mostantól csak aláírt, lejáró címmel nyílik, és a verziónak az adott oldalhoz kell tartoznia. Az admin „Előnézet” gombjai maguk készítik az aláírt címet; a saját kódban a `_slug_preview` helyett a `HgabkaNodeBundle_preview` útvonalat (node translation id) kell használni.
- Új: „Megosztható link” a szerkesztőben: 1, 7 vagy 30 napig érvényes előnézet belépés nélkül (szerkesztési jog kell hozzá). Visszavonni az `APP_SECRET` cseréjével lehet.
- Javítás: áthelyezéskor csak a szerkesztett nyelv URL-je számolódott újra, a többi a következő mentésig a régi címen maradt. Mostantól minden nyelvé (az aloldalaké is) azonnal, és ezekhez is létrejön az átirányítás.

## 8.13.0

- Új: előnézet a headless API-ban. A `GET /pages/{locale}/{slug}?preview=<token>` a piszkozatot vagy az offline oldalt adja `private, no-store` fejlécekkel (a válaszban `preview: true`). A tokent a `PreviewLink::generateToken()` készíti: egyetlen oldal egyetlen verziójára szól, lejár, és az `APP_SECRET`-tel van aláírva (a host nem számít bele, ezért a frontend bárhonnan továbbadhatja). Hibás, lejárt vagy másik oldalra szóló token és nem létező verzió ugyanaz a 404. Az `APP_SECRET` cseréje az összes kiadott tokent visszavonja.
- Új: `hgabka_node.api.preview_url` (pl. `https://pelda.hu/preview?token={token}&locale={locale}&slug={slug}`). Megadva az admin „Előnézet” gombja és a megosztható link a headless frontendre mutat; üresen minden marad a régi.
- `PreviewLink` konstruktora egy opcionális negyedik paramétert kapott (a titok), az `ApiController`-é és a `PreviewController`-é szintén egy-egy opcionálisat: aki ezeket örökli vagy kézzel példányosítja, annak nem kell változtatnia.
- Eltávolítva: a `NodeRepository::getNodeForSlug()` (nem létező mezőkre keresett, ezért mindig hibára futott, nem használta senki) és a `Resources/DoctrineMigrations/Version20130611131506.php` (régi, sehol nem hivatkozott migráció, nem létező osztályokra épült).
- A `QueuedNodeTranslationAction::$user` property típusa `mixed` lett (a felhasználó osztályt a `MappingListener` állítja be, a bundle nem ismeri); a getter és a setter továbbra is `?AbstractUser`. Aki az entitást örökli és ezt a property-t újradeklarálja, annak is `mixed` típust kell adnia.
- A bundle forrása PHPStan 5-ös szinten, Doctrine-bővítménnyel hibamentes.

## 8.14.0

- Új: a `Helper\CopyTranslation\CopyTranslationProviderInterface` (autokonfigurációval regisztrálódik) lehetőségeket kínál az oldal másik nyelvből másolásához, pl. gépi fordítást (`hgabka/auto-translation-bundle`). Az admin a le nem fordított oldal képernyőjén linkként („Másolás és fordítás”), a „Másik nyelvről másolás” ablakban választóként mutatja a lehetőségeket; a választott kulcs a másoló műveletekhez a `translate` kéréspárameterként kerül, a fordítást a lehetőség kínálója végzi a `COPY_PAGE_TRANSLATION` és `RECOPY_PAGE_TRANSLATION` eseményen. Implementáció nélkül semmi nem változik.
- Új: a `node_copy_translation_options()` Twig függvény a lehetőségeket adja a sablonoknak (`#[AsTwigFunction]`).

## 8.14.1

- Javítás: a `CopyTranslationProviderInterface` implementációi nem kapták meg a `hgabka_node.copy_translation_provider` címkét (az interfész attribútumát a Symfony csak a `load()`-dal betöltött könyvtárak interfészeire veszi figyelembe), ezért a „Másolás és fordítás” lehetőségek nem jelentek meg az adminban. Mostantól a bundle explicit autokonfigurációval címkézi őket, mint a `PageNormalizerInterface` implementációit. Az interfészről a hatástalan `#[AutoconfigureTag]` attribútum kikerült.

## 8.14.2

- A `NodeAdmin::configureQuery()` a `ProxyQuery<Node>` típust adja meg (PHPStan 7-es szint), a `HgabkaNodeExtension` importsorrendje a csfixnek megfelelő.

## 8.14.3

- A nyelvek `list<string>` típusa miatt a felesleges `array_values()` kikerült, az üres nyelvlista első eleme `null` (nem `false`) a `SlugRouter`-ben.

## 8.14.4

- Javítás: a `PermissionsFormWidget::$identifier` property `mixed` típusú, mint az `utils-bundle` 8.12.2 `FormWidget`-jében (típus nélkül az osztály nem fordult le: `Type of ... must be mixed`). Követelmény: `hgabka/utils-bundle` ^8.12.2.

## 8.15.0

- Új: „Fordítás újra” ablak (`_modals.html.twig`): forrás nyelv, fordítási szolgáltató (az első elem az alapértelmezett) és „Fordít” gomb. A `copyTranslationOptions` változót a `CopyTranslationProviderInterface` szolgáltatók adják (lásd `hgabka/auto-translation-bundle` 8.3.0).
- Új: a `recopyfromotherlanguage` művelet a `latest` paraméterrel a forrás nyelv legfrissebb verzióját másolja (a nem publikált piszkozatot is), nélküle továbbra is a publikusat.
- Új: „Piszkozat elvetése” művelet (`HgabkaNodeBundle_nodes_discarddraft`, CSRF-védett POST) és gomb a piszkozat nézeten: törli a nyelvi változat összes piszkozatát (a publikus változat nem változik), és a `hgabka_node.discardDraft` eseményt (`Events::DISCARD_DRAFT`) küldi, hogy a többi bundle az oldalhoz tartozó adatait (pagepartok, SEO) törölhesse.
- Fordítások: `hg_node.modal.retranslate.*`, `hg_node.admin.discard_draft.*` (hu, en).

## 8.15.1

- Javítás: a `PermissionsFormWidget::$identifier` PHPDoc-ja `null|string` (a `utils-bundle` 8.13.1 szülő property-jével egyezik); a `utils-bundle` ^8.13.1 fejlesztői függőség.
- Új: GitHub Actions CI (tesztek és PHPStan 7-es szint), a fejlesztői függőségek között a vizsgált csomagokkal.

## 8.16.0

**Törött linkek.** Az admin „Törött linkek” oldala és a `hgabka:links:check` parancs felsorolja a tartalomban lévő, sehová nem vezető linkeket.

- Átnézi az adatbázis szöveges és JSON mezőit: a `[NT12]` és `[M12]` hivatkozásokat, a HTML `href` és `src` attribútumait, a teljes címeket, és a linknek szánt mezőkben (`url`, `link`, `href`, `target`) a `/` kezdetű útvonalakat.
- A belső linkeket minden alkalommal ellenőrzi (törölt, nem publikált vagy nem létező oldal és fájl; az átirányítások számítanak).
- A külső linkeket csak a `hgabka:links:check --external` kéri le (ehhez `symfony/http-client` kell). Az eredmény a cache-be kerül, onnan látja az admin; a cache ürítése után újra kell futtatni. Cron példa: `0 3 * * 1 bin/console hgabka:links:check --external`.
- A régi oldalverziók linkjei nem számítanak. A sablonokba és a konfigurációba írt linkeket nem látja.
- Kihagyandó entitások: `hgabka_node.link_check_ignored_entities`.
- Követelmény: `hgabka/media-bundle` ^8.14.0. Az új route a bundle `routing.yaml` fájljával jön.

**Tartalom-ellenőrzés.** Az admin „Tartalom-ellenőrzés” oldala a publikus oldalak hiányosságait sorolja fel: meta leírás (a `noindex` oldalaknál nem), alt szöveg nélküli képek (képblokk és a szövegbe illesztett `<img>`), hiányzó vagy nem publikált fordítás a `requiredlocales` nyelvein. A sablonokba írt képeket nem látja.

## 8.16.1

- A „Törött linkek”, a „Tartalom-ellenőrzés” és a „Megosztható előnézeti link” oldal a projekt admin sablonját használja (nyelvválasztó, fejléc, böngészőfül), nem a Sonata alapértelmezettjét.

## 8.17.0

- Új: `GET /nodes/{id}/children/{locale}`, a headless API gyerekoldal-listája (`type`, `sort`, `limit`, `offset`, `expand=page`).
- Új: `PageSerializer::serializeSummary()` és `getTypeForClass()` (az oldal típusa betöltés nélkül, a node `refEntityName`-jéből).
- Új: szerződés-teszt a headless API válaszaira (`tests/Api/snapshots`).
- Javítás (nem visszafelé kompatibilis a JSON-ban): az üres `page` kulcs `{}` (korábban `[]`), mint a `parts`; a frontend így mindig objektumot kap.

## 8.18.0

- Új: `make:hgabka:page` (MakerBundle): új oldaltípus váza (entitás, admin űrlap, sablonok, `content` fajtánál oldalsablon-konfiguráció). Lásd fent. Követelmény: `hgabka/pagepart-bundle` ^8.12.0 (a mezők kezelése és a kódgenerálás közös része ott van).
- Új: `hgabka:demo:load` és `hgabka:demo:clean`: demo (teszt) tartalom a projekt saját oldaltípusaiból és pagepartjaiból, és annak teljes, nyomtalan törlése. Lásd fent. A mezők kitöltése (`Demo\ValueGenerator`), a tervezés és az építés (`Demo\DemoGenerator`, a `PageCreatorService` és a `PagePartCreatorService`-szel), a képek (`Demo\DemoMedia`) és a törlés (`Demo\DemoPurger`) külön osztály.

## 8.19.0

- Új: `hgabka:nodes:cron` (óránként, `0 * * * *`) és `hgabka:links:check` (éjjel 03:30, és külön heti `--external` futás vasárnap 04:00, csak ha van `symfony/http-client`) `#[AsCronJob]` jelölést kapott: a `hgabka/cron-bundle` ezzel az ütemezéssel futtatja őket, a projekt a konfigurációban felülírhatja vagy kikapcsolhatja. A cron-bundle nélkül a jelölés nem csinál semmit. Figyelem: az időzített publikálás időpontját a szerkesztő `hgabka_node.publish_later_stepping` lépésekben (alapból 15 perc) választja, az óránkénti futással egy oldal akár egy órát is késhet. Pontos időzítéshez futtasd negyedóránként (`*/15 * * * *`), vagy állítsd a lépést 60-ra. A jelölések leírása fordítási kulcs (`hg_node.cron.update_nodes`, `hg_node.cron.check_links`, `hg_node.cron.check_links_external`), magyar és angol fordítással, így az admin lefordítva mutatja. Követelmény: `hgabka/utils-bundle` ^8.15.0.

## 8.20.0

- Új: verzió-összehasonlítás az adminban (lásd a „Verzió-összehasonlítás” szakaszt). Új útvonalak a bundle `routing.yaml`-jában (`/cms/compare`), új konfig: `hgabka_node.version_compare.content_selector`.
- Új függőség: `ext-dom`.

## 8.21.0

- Új: mezőlista a verzió-összehasonlításban (az oldal mezői, SEO, pagepart időzítés). Headless projektben is megnyitható.

## 8.21.1

- A verzió-összehasonlító oldal a Sonata oldalak fejlécét használja (cím, breadcrumb, vissza gomb).

## 8.22.0

- Új: a `hgabka:links:check` a futás végén `LinkCheck\LinksCheckedEvent` eseményt vált ki (a törött linkek listája, üres, ha nincs). A `hgabka/notification-bundle` ^8.1 ebből készít admin értesítést.

## 8.23.0

- `GET /openapi.json`: a headless API OpenAPI 3.1 leírása. Más bundle vagy a projekt az `OpenApiProviderInterface`-szel adhat hozzá végpontot.

## 8.23.1

- Az `openapi.json`-ba csak az importált API-k sémái kerülnek be.

## 8.24.0

- Új: az oldal API-válaszában `canonical` és `jsonLd`; `hgabka_node.api.frontend_url`. Kell hozzá a seo-bundle 8.15.
- Javítás: a `translations` mező csak az online fordításokat adja.
- A JSON hibaválasz, a sütik eltávolítása és az OpenAPI leírás (író műveletek is) a többi hgabka bundle végpontjaira is érvényes.

## 8.25.0

- Az oldalak műveletei opcionálisan audit naplóba kerülnek (`hgabka_node.audit_log`, lásd [Audit napló](#audit-napló)); a `hgabka/logger-bundle` 8.12 kell hozzá.

## 8.26.0

- Az admin dátumai (verziók, időzítés, előnézet-megosztás, törött linkek, összehasonlítás) a `hgabka/utils-bundle` 8.21 közös formátumában (a nyelv hosszú dátuma) jelennek meg.

## 8.27.0

- Az időzített műveletek felhasználója a Symfony `UserInterface` típusú, a bundle nem függ a `utils-bundle` felhasználó osztályától (`utils-bundle` 8.22-höz).

## 8.27.1

- Az időzített feladatok rövid, fordítható címet kaptak, ezt mutatja a `hgabka/cron-bundle` adminja a parancsnév helyett. A `hgabka/utils-bundle` 8.23 vagy újabb kell.

## 8.28.0

- Oldal lomtár (`/admin/cms/trash`, a menüben az Oldalak csoportban): az együtt törölt oldalak egy sorban, visszaállítás és végleges törlés soronként és tömegesen, a rájuk mutató linkek.
- A visszaállított oldal offline. A vele törölt aloldalak és a törölt szülők is visszaállnak; ha a címe közben foglalt lett, számozott címet kap.
- Végleg törölni csak a `hgabka_node.trash_purge_role` (alapból `ROLE_SUPER_ADMIN`) tud. Belső névvel (`internalName`) ellátott oldal nem törölhető véglegesen. Automatikus törlés nincs.
- **Séma:** a `hg_node_nodes` tábla két új oszlopa: `deleted_at`, `deleted_by`. Migrációt kell futtatni. A korábban törölt oldalaknak nincs törlési ideje, ezek egyenként jelennek meg.

## 8.28.1

- Lomtár: a „Lomtár ürítése” gomb a címsor jobb szélén.

## Licenc

MIT, lásd: [LICENSE](LICENSE).
