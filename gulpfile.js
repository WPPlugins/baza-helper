const { src, dest, watch, series, parallel } = require('gulp');
const fs           = require('fs');
const path         = require('path');
const sass         = require('gulp-sass')(require('sass'));
const postcss      = require('gulp-postcss');
const autoprefixer = require('autoprefixer');
const cssnano      = require('cssnano');
const terser       = require('gulp-terser');
const rename       = require('gulp-rename');

const css = (entry, out, destination) => () => src(entry)
    .pipe(sass({ outputStyle: 'expanded', silenceDeprecations: ['legacy-js-api'] }))
    .pipe(postcss([autoprefixer()]))
    .pipe(rename(out))
    .pipe(dest(destination))
    .pipe(postcss([cssnano({ preset: 'default' })]))
    .pipe(rename({ suffix: '.min' }))
    .pipe(dest(destination));

function icons(done) {
    require('child_process').execFileSync('node', [path.join(__dirname, 'tools/build-icons.mjs')], { stdio: 'inherit' });
    done();
}

const front  = css('assets/scss/front.scss', 'front.css', 'assets/css');
const widgets = css('assets/scss/widgets.scss', 'widgets.css', 'assets/css');
const admin  = css('assets/scss/admin.scss', 'admin.css', 'assets/css');
const editor = css('assets/scss/editor.scss', 'editor.css', 'assets/css');

// Front-end scripts are minified next to their sources; PHP prefers the .min.js when present.
const SCRIPTS = [
    'assets/js/image-formats.js', 'assets/js/optimization.js', 'assets/js/lazy-video.js', 'assets/js/facade.js', 'assets/js/cookie-consent.js', 'assets/js/cta.js', 'assets/js/front-replace.js', 'assets/js/journey.js', 'assets/js/admin-bar-live.js', 'assets/js/rucss-collect.js', 'assets/js/admin-bar-fit.js',
    'includes/landing/assets/tracking.js',
];

function scripts() {
    return src(SCRIPTS, { base: '.' })
        .pipe(terser())
        .pipe(rename({ suffix: '.min' }))
        .pipe(dest('.'));
}

// The core of every admin page, one file: the shared pieces (notice, tooltip, confirm dialog, accordion, shell, media picker). Each source is an
// IIFE; here it also gets a try/catch so one broken piece never stops the rest. The tab and screen modules stay their own files (the release
// builds leave out the Pro ones) and are loaded by includes/assets.php.
const ADMIN_CORE = [
    'assets/js/toast.js', 'assets/js/admin/tooltip.js', 'assets/js/admin/pager.js', 'assets/js/admin/baza-helper-confirm.js', 'assets/js/admin/accordion.js',
    'assets/js/admin/theme-shell.js', 'assets/js/admin/media-upload.js', 'assets/js/admin/autowidth.js', 'assets/js/admin/table-sort.js', 'assets/js/admin/table-responsive.js', 'assets/js/admin/auto-submit.js',
];

function adminCore(done) {
    const body = ADMIN_CORE.map((file) => {
        const source = fs.readFileSync(path.join(__dirname, file), 'utf8');
        return '/* ' + file + ' */\ntry {\n' + source + '\n} catch (error) { if (window.console) { console.error("baza-helper: ' + path.basename(file) + '", error); } }\n';
    }).join('\n');
    fs.writeFileSync(path.join(__dirname, 'assets/js/admin-core.js'), body);
    done();
}
const adminCoreMin = () => src('assets/js/admin-core.js').pipe(terser()).pipe(rename({ suffix: '.min' })).pipe(dest('assets/js'));
const adminScripts = series(adminCore, adminCoreMin);

function watchFiles() {
    watch('assets/scss/**/*.scss', parallel(front, widgets, admin, editor));
    // A script that changed is minified on its own; the other scripts are not touched.
    watch(SCRIPTS).on('change', function (file) { return src(file, { base: '.' }).pipe(terser()).pipe(rename({ suffix: '.min' })).pipe(dest('.')); });
    watch(ADMIN_CORE, adminScripts);
    // Whatever changes in the plugin (or is built from it) reaches the local site's copy of the free plugin a moment later.
    watch(['baza-helper.php', 'uninstall.php', 'readme.txt', 'includes/**', 'assets/**', 'languages/**', 'tools/build/**'], { delay: 1500 }, syncFree);
}

// ── Translations ─────────────────────────────────────────────────────────────────────────────────
//
//   npx gulp pot     -> languages/baza-helper.pot  (every translatable string in the PHP files)
//   npx gulp po      -> adds the strings a .po file lacks (empty, keeping all existing translations), then compiles .mo
//   npx gulp mo      -> compiles the .po files to .mo only
//   npx gulp i18n    -> pot, then po (what `release` runs)
//
// Strings used in JavaScript reach the page through wp_localize_script(), so scanning the PHP is enough.
const { WP_Pot } = require('wp-pot');
const gettextParser = require('gettext-parser');
const LANGUAGES = path.join(__dirname, 'languages');
const POT_FILE = path.join(LANGUAGES, 'baza-helper.pot');

// wp-pot only looks inside a fixed list of AST properties and so misses, for example, strings in `foreach ( array( ... ) as $x )`.
// This parser walks every node instead, so no __() call is skipped.
const phpParserModule = require('wp-pot/dist/php-translation-parser');
class FullWalkParser extends phpParserModule.PhpParser {
    constructor(options) {
        super(options);
        const walk = (node) => {
            const found = [];
            if (Array.isArray(node)) { node.forEach((child) => found.push(...walk(child))); return found; }
            if (!node || typeof node !== 'object') { return found; }
            if (node.kind === 'call') { found.push(...this.parseFunctionCall(node)); }
            Object.keys(node).forEach((key) => {
                if (key !== 'loc' && key !== 'leadingComments' && key !== 'trailingComments' && node[key] && typeof node[key] === 'object') { found.push(...walk(node[key])); }
            });
            return found;
        };
        this.parseCodeTree = walk;
    }
}
phpParserModule.PhpParser = FullWalkParser;

function pot(done) {
    const template = new WP_Pot({
        pathsRelativeTo: __dirname,
        php: { textdomain: 'baza-helper' },
        pot: {
            package: 'Baza Helper',
            bugReport: 'https://bazadevelopers.com/',
            lastTranslator: 'Baza Developers',
            team: 'Baza Developers',
            extraHeaders: { 'X-Domain': 'baza-helper' },
        },
    });
    template.parse(['**/*.php', '!node_modules/**', '!vendor/**', '!tests/**', '!tools/**']);
    template.writePot(POT_FILE);
    done();
}

const poFiles = () => fs.readdirSync(LANGUAGES).filter((name) => /\.po$/.test(name)).map((name) => path.join(LANGUAGES, name));

function compileMo(done) {
    poFiles().forEach((file) => {
        const parsed = gettextParser.po.parse(fs.readFileSync(file));
        fs.writeFileSync(file.replace(/\.po$/, '.mo'), gettextParser.mo.compile(parsed));
    });
    done();
}

// Adds every msgid of the .pot that a .po lacks, with an empty translation. Nothing already translated is touched.
function mergePo(done) {
    const template = gettextParser.po.parse(fs.readFileSync(POT_FILE));
    let added = 0;
    poFiles().forEach((file) => {
        const parsed = gettextParser.po.parse(fs.readFileSync(file));
        Object.keys(template.translations).forEach((context) => {
            parsed.translations[context] = parsed.translations[context] || {};
            Object.keys(template.translations[context]).forEach((msgid) => {
                if (msgid === '' || parsed.translations[context][msgid]) { return; }
                const entry = template.translations[context][msgid];
                parsed.translations[context][msgid] = Object.assign({}, entry, { msgstr: entry.msgid_plural ? ['', ''] : [''] });
                added++;
            });
        });
        fs.writeFileSync(file, gettextParser.po.compile(parsed, { foldLength: 0 }));
    });
    console.log('Added ' + added + ' empty entries to the .po files');
    done();
}

exports.pot = pot;
exports.mo = compileMo;
exports.po = series(mergePo, compileMo);
exports.i18n = series(pot, exports.po);

exports.front   = front;
exports.widgets = widgets;
exports.admin   = admin;
exports.editor  = editor;
exports.scripts = scripts;
exports.icons   = icons;
exports.build   = series(icons, parallel(front, widgets, admin, editor, scripts, adminScripts));
// The watch only follows the changes: a stylesheet rebuilds its css, a script rebuilds its own minified file. The full build is `gulp release`.
exports.watch   = series(syncFree, watchFiles);
exports.default = exports.build;

// ── Release: three variants, built by tools/build-release.mjs ───────────────────────────────────
//
//   npx gulp release   -> ~/Desktop/wordpress-plugins/baza-helper/{trunk,tags/<version>,assets,free,main} (SVN commit stays yours)
//                         and ~/Desktop/PLUGINS-RELEASE/ baza-helper.zip (WordPress.org), baza-helper-free.zip (self-hosted free,
//                         Pro tools replaced by Pro placeholders), baza-helper-pro.zip (full paid build).
//   BAZA_HELPER_RELEASE_PATH=/some/dir npx gulp release
//
// Markers and file lists that decide what each variant holds are described at the top of tools/build-release.mjs.
const { execFileSync } = require('child_process');
const releasePath = process.env.BAZA_HELPER_RELEASE_PATH || '/Users/navrocky/Desktop/PLUGINS-RELEASE';
const WPORG_ROOT = process.env.BAZA_HELPER_WPORG_PATH || '/Users/navrocky/Desktop/wordpress-plugins/baza-helper';

function releaseVariants(done) {
    execFileSync('node', [path.join(__dirname, 'tools/build-release.mjs'), '--all'], { stdio: 'inherit', env: Object.assign({}, process.env, { BAZA_HELPER_WPORG_PATH: WPORG_ROOT }) });
    fs.mkdirSync(releasePath, { recursive: true });
    [['baza-helper.zip', 'baza-helper.zip'], ['baza-helper-free.zip', 'baza-helper-free.zip'], ['baza-helper-pro.zip', 'baza-helper-pro.zip']].forEach(([from, to]) => {
        fs.copyFileSync(path.join(WPORG_ROOT, from), path.join(releasePath, to));
        console.log('release <- ' + to);
    });
    done();
}

// ── Free build into a local site ─────────────────────────────────────────────────────────────────
//
//   npx gulp sync   -> the free build is copied over the plugin folder of the local site (BAZA_HELPER_SYNC_PATH, default bazadev.loc);
//                      `npx gulp watch` does it first and again after every change.
const SYNC_PATH = process.env.BAZA_HELPER_SYNC_PATH || '/Users/navrocky/Desktop/www/bazadev/wp-content/plugins/baza-helper';

function syncFree(done) {
    if (!fs.existsSync(SYNC_PATH)) { done(); return; }
    try {
        execFileSync('node', [path.join(__dirname, 'tools/build-release.mjs'), '--sync=' + SYNC_PATH], { stdio: 'inherit' });
    } catch (error) {
        console.error('sync failed: ' + error.message);
    }
    done();
}
exports.sync = syncFree;

exports.release = series(exports.build, exports.i18n, releaseVariants);
exports.wporg = exports.release;
