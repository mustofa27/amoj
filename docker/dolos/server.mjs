import http from 'node:http';
import fs from 'node:fs/promises';
import path from 'node:path';
import os from 'node:os';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);
const PORT = Number(process.env.DOLOS_PORT || 3005);
const AUTH_TOKEN = process.env.DOLOS_AUTH_TOKEN || '';

function parseCsvLine(line) {
    const out = [];
    let current = '';
    let inQuotes = false;
    for (let i = 0; i < line.length; i++) {
        const ch = line[i];
        if (ch === '"') {
            if (inQuotes && line[i + 1] === '"') {
                current += '"';
                i++;
            } else {
                inQuotes = !inQuotes;
            }
        } else if (ch === ',' && !inQuotes) {
            out.push(current);
            current = '';
        } else {
            current += ch;
        }
    }
    out.push(current);
    return out;
}

function parseCsv(text) {
    const lines = text.split(/\r?\n/).filter((l) => l.trim().length > 0);
    if (lines.length < 2) return [];
    const headers = parseCsvLine(lines[0]);
    return lines.slice(1).map((line) => {
        const cols = parseCsvLine(line);
        const row = {};
        headers.forEach((h, idx) => {
            row[h.trim()] = cols[idx] ?? '';
        });
        return row;
    });
}

async function analyzeWithDolos({ language = 'cpp', boilerplate = '', submissions = [], threshold = 0.5 }) {
    const workDir = await fs.mkdtemp(path.join(os.tmpdir(), 'amoj-dolos-'));
    const outDir = path.join(workDir, 'out');
    await fs.mkdir(outDir, { recursive: true });

    try {
        const ext = language === 'c' ? 'c' : 'cpp';
        const infoRows = ['filename,full_name'];
        const idByFile = new Map();

        for (const sub of submissions) {
            const filename = `sub_${sub.submission_id}.${ext}`;
            idByFile.set(filename, Number(sub.submission_id));
            await fs.writeFile(path.join(workDir, filename), String(sub.source_code ?? ''), 'utf8');
            infoRows.push(`${filename},"${String(sub.label || sub.submission_id).replace(/"/g, '""')}"`);
        }

        const infoCsvPath = path.join(workDir, 'info.csv');
        await fs.writeFile(infoCsvPath, infoRows.join('\n'), 'utf8');

        const args = ['run', '-f', 'csv', '-l', language, '-o', outDir];

        if (boilerplate && boilerplate.trim().length > 0) {
            const ignorePath = path.join(workDir, `boilerplate.${ext}`);
            await fs.writeFile(ignorePath, boilerplate, 'utf8');
            args.push('-i', ignorePath);
        }

        args.push(infoCsvPath);

        await execFileAsync('dolos', args, { cwd: workDir, timeout: 60000, maxBuffer: 16 * 1024 * 1024 });

        const pairsCsv = await fs.readFile(path.join(outDir, 'pairs.csv'), 'utf8');
        const pairRows = parseCsv(pairsCsv);

        const pairs = [];
        for (const row of pairRows) {
            const similarity = Number(row.similarity || 0);
            if (similarity < threshold) continue;

            const leftName = path.basename(row.leftFilePath || '');
            const rightName = path.basename(row.rightFilePath || '');
            const idA = idByFile.get(leftName);
            const idB = idByFile.get(rightName);
            if (!idA || !idB) continue;

            pairs.push({
                submission_a_id: idA,
                submission_b_id: idB,
                similarity_score: Number(similarity.toFixed(4)),
                longest_fragment: Number(row.longestFragment || 0),
                total_overlap: Number(row.totalOverlap || 0),
                matched_fragments: [],
            });
        }

        return { engine: 'dolos', pairs };
    } finally {
        await fs.rm(workDir, { recursive: true, force: true });
    }
}

const server = http.createServer(async (req, res) => {
    if (req.method === 'GET' && req.url === '/health') {
        res.writeHead(200, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ status: 'ok', engine: 'dolos' }));
        return;
    }

    if (req.method === 'POST' && req.url === '/analyze') {
        if (AUTH_TOKEN && req.headers['x-dolos-token'] !== AUTH_TOKEN) {
            res.writeHead(401, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: 'Unauthorized' }));
            return;
        }

        let body = '';
        for await (const chunk of req) {
            body += chunk;
        }

        try {
            const payload = JSON.parse(body || '{}');
            const result = await analyzeWithDolos(payload);
            res.writeHead(200, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify(result));
        } catch (err) {
            res.writeHead(500, { 'Content-Type': 'application/json' });
            res.end(JSON.stringify({ error: err?.message || 'Dolos analysis failed' }));
        }
        return;
    }

    res.writeHead(404, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify({ error: 'Not found' }));
});

server.listen(PORT, '0.0.0.0', () => {
    console.log(`AMOJ Dolos AST Sidecar listening on :${PORT}`);
});
