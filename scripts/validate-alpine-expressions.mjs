import fs from 'node:fs';
import path from 'node:path';
import { generateRuntimeFunction } from '../node_modules/@alpinejs/csp/src/parser.js';

const viewsRoot = path.resolve('resources/views');
const bladeFiles = [];

function collect(directory) {
    for (const entry of fs.readdirSync(directory, { withFileTypes: true })) {
        const fullPath = path.join(directory, entry.name);
        if (entry.isDirectory()) collect(fullPath);
        else if (entry.name.endsWith('.blade.php')) bladeFiles.push(fullPath);
    }
}

function prepare(expression) {
    return expression
        .replace(/@js\((?:[^()]|\([^()]*\))*\)/g, 'null')
        .replace(/\{\{[\s\S]*?\}\}/g, 'false')
        .replaceAll('&lt;', '<')
        .replaceAll('&gt;', '>')
        .replaceAll('&amp;', '&');
}

collect(viewsRoot);

const failures = [];
let checked = 0;
const tagPattern = /<(?!x-)(?:[^>"']|"[^"]*"|'[^']*')+>/g;
const directivePattern = /(?:\s|^)(x-(?!for\b)[\w.:-]+|@[\w.:-]+|:(?:name|key|value|class|disabled|href))="([^"]*)"/g;

for (const file of bladeFiles) {
    const source = fs.readFileSync(file, 'utf8');
    for (const tag of source.match(tagPattern) ?? []) {
        for (const match of tag.matchAll(directivePattern)) {
            const [, directive, rawExpression] = match;
            if (rawExpression.trim() === '') continue;
            const expression = prepare(rawExpression);
            try {
                generateRuntimeFunction(expression);
                checked++;
            } catch (error) {
                failures.push({
                    file: path.relative(process.cwd(), file),
                    directive,
                    expression: rawExpression,
                    error: error.message,
                });
            }
        }
    }
}

if (failures.length) {
    for (const failure of failures) {
        console.error(`${failure.file}: ${failure.directive}="${failure.expression}"`);
        console.error(`  ${failure.error}`);
    }
    process.exit(1);
}

console.log(`Validated ${checked} Alpine CSP expressions in ${bladeFiles.length} Blade views.`);
