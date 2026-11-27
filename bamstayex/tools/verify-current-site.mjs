import fs from 'node:fs';

const files = ['index.php', 'partials/head.php', 'partials/navbar.php', 'partials/sections.php', 'partials/footer.php', 'partials/modals.php', 'partials/chatbot.php', 'assets/js/site.js', 'assets/js/chatbot.js'];
const content = files.map((f) => fs.readFileSync(f, 'utf8')).join('\n');
const newCss = fs.readFileSync('assets/css/current-site.css', 'utf8');
const siteCss = fs.readFileSync('assets/css/site.css', 'utf8');
const have = newCss + '\n' + siteCss;

const escForCss = (t) => t.replace(/([^\w-])/g, '\\$1');
const seen = new Set();
const collectFromClassAttrs = () => {
  for (const m of content.matchAll(/(?:class|className)\s*=\s*["'`]([^"'`]+)["'`]/g)) {
    for (const tok of m[1].split(/\s+/)) {
      if (!tok) continue;
      if (/[\$<>[\]{}()]/.test(tok) && !/^[\w.-]+(\[[^\]]+\])?$/.test(tok)) continue; // PHP / template junk
      if (tok.length > 80) continue;
      seen.add(tok);
    }
  }
};
const collectFromClassList = () => {
  for (const m of content.matchAll(/classList\.(?:add|remove|toggle)\(\s*([^)]+)\)/g)) {
    for (const s of m[1].matchAll(/['"]([\w-]+)['"]/g)) seen.add(s[1]);
  }
};
collectFromClassAttrs();
collectFromClassList();

// tokens that are Tailwind arbitrary values need their full form in CSS; literal others feed through
const missing = [...seen].filter((t) => {
  if (have.includes(escForCss(t))) return false;
  if (have.includes(t)) return false;
  return true;
}).sort();

console.log(JSON.stringify({ classTokens: seen.size, missingCount: missing.length, missing }, null, 2));
