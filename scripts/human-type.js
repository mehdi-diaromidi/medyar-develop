#!/usr/bin/env node
/**
 * Types code into a file like a person would (for screen recordings).
 * No dependencies. Open the target file in VS Code first: it refreshes live as text appears.
 *
 * Usage:
 *   node scripts/human-type.js <target-file> [source-file] [--speed=1] [--typos=1]
 *
 *   target-file  file that gets written (created or emptied first)
 *   source-file  text to type; defaults to the demo function below
 *   --speed=2    twice as fast (0.5 = slower). Default 1.
 *   --typos=0    never make mistakes (default 1: now and then a wrong letter is deleted and retyped)
 *
 * Tip: open the target in VS Code, start your screen recorder, then run the script in the terminal.
 * Press Ctrl+C to stop; what was typed so far stays in the file.
 */
'use strict';

const fs = require('fs');
const path = require('path');

const DEMO = `<?php
/**
 * Returns the loyalty stamps a patient still needs for the next discount.
 *
 * @param int $completed Completed services.
 * @param int $goal      Stamps required for a reward (default 5).
 * @return int
 */
function mns_stamps_left( int $completed, int $goal = 5 ): int {
	if ( $goal < 1 ) {
		return 0;
	}

	$in_card = $completed % $goal;

	return 0 === $in_card ? $goal : $goal - $in_card;
}
`;

const args = process.argv.slice(2);
const flags = Object.fromEntries(
	args.filter((a) => a.startsWith('--')).map((a) => {
		const [k, v] = a.slice(2).split('=');
		return [k, v === undefined ? '1' : v];
	})
);
const files = args.filter((a) => !a.startsWith('--'));

if (!files[0]) {
	console.log('Usage: node scripts/human-type.js <target-file> [source-file] [--speed=1] [--typos=1]');
	process.exit(1);
}

const target = path.resolve(files[0]);
const text = files[1] ? fs.readFileSync(path.resolve(files[1]), 'utf8') : DEMO;
const speed = Math.max(0.1, parseFloat(flags.speed || '1'));
const typos = parseFloat(flags.typos === undefined ? '1' : flags.typos) > 0;

const sleep = (ms) => new Promise((r) => setTimeout(r, ms / speed));
const rand = (a, b) => a + Math.random() * (b - a);
const NEAR = 'qwertyuiop asdfghjkl zxcvbnm';

fs.mkdirSync(path.dirname(target), { recursive: true });
fs.writeFileSync(target, '');
let out = '';
const flush = () => fs.writeFileSync(target, out);

function wrongKey(ch) {
	const i = NEAR.indexOf(ch.toLowerCase());
	if (i < 0 || ch === ' ') return null;
	const j = Math.min(NEAR.length - 1, Math.max(0, i + (Math.random() < 0.5 ? -1 : 1)));
	return NEAR[j] === ' ' ? null : NEAR[j];
}

(async () => {
	console.log('Typing into: ' + target);
	try {
		require('child_process').spawn('code', ['-r', target], { shell: true, stdio: 'ignore' });
	} catch (e) {
		console.log("Open the file above in VS Code yourself ('code' command not found).");
	}
	await sleep(3000);
	for (let i = 0; i < text.length; i++) {
		const ch = text[i];

		if (typos && /[a-z]/i.test(ch) && Math.random() < 0.025) {
			const bad = wrongKey(ch);
			if (bad) {
				out += bad;
				flush();
				await sleep(rand(120, 220));
				await sleep(rand(250, 500)); // notices the mistake
				out = out.slice(0, -1);
				flush();
				await sleep(rand(90, 160));
			}
		}

		out += ch;
		flush();

		let delay = rand(45, 120);
		if (ch === ' ') delay += rand(0, 60);
		if (/[(){};,.]/.test(ch)) delay += rand(30, 110);
		if (ch === '\n') delay = rand(300, 700); // thinks before the next line
		if (ch === '\n' && text[i + 1] === '\n') delay += rand(400, 900); // blank line = longer pause
		if (Math.random() < 0.02) delay += rand(400, 900); // random hesitation
		await sleep(delay);
	}
	await sleep(800);
	console.log('\nDone: ' + target);
})();

process.on('SIGINT', () => {
	console.log('\nStopped. Typed so far is saved in the file.');
	process.exit(0);
});
