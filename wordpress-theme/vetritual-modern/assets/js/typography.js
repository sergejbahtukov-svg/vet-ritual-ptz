(function () {
  const words = "а|и|но|или|да|либо|как|что|если|чтобы|зато|когда|в|во|к|ко|с|со|у|о|об|обо|от|ото|до|для|на|над|под|по|за|из|изо|из-за|из-под|без|безо|при|про|пред|перед|через|между";
  const beforeBreak = new RegExp(
    `(?:^|[\\s([{«„“"‘'—–])(?:${words})(?=([ \\t\\r\\n\\f]+)[([{«„“"‘']*[\\p{L}\\p{N}])`,
    "giu"
  );
  const skip = "br, wbr, img, svg, iframe, script, style, noscript, template, pre, code, kbd, samp, input, textarea, select, [contenteditable]";
  const runs = [];
  let run = [];

  function endRun() {
    if (run.length) {
      runs.push(run);
      run = [];
    }
  }

  function readText(node) {
    if (node.nodeType === Node.TEXT_NODE) {
      if (node.data.length) {
        run.push(node);
      }
      return;
    }

    if (node.nodeType !== Node.ELEMENT_NODE) {
      return;
    }

    if (node.matches(skip)) {
      endRun();
      return;
    }

    const display = getComputedStyle(node).display;
    const isInline = display === "inline" || display === "contents";
    if (!isInline) endRun();
    node.childNodes.forEach(readText);
    if (!isInline) endRun();
  }

  function bindWords(nodes) {
    // Inline links and emphasis can split a phrase or its whitespace across nodes.
    const text = nodes.map((node) => node.data).join("");
    const matches = text.matchAll(beforeBreak);
    let match = matches.next().value;
    let nodeStart = 0;

    for (const node of nodes) {
      const value = node.data;
      const nodeEnd = nodeStart + value.length;
      let formatted = "";
      let cursor = 0;

      while (match) {
        const spaceStart = match.index + match[0].length;
        if (spaceStart >= nodeEnd) break;

        const spaceEnd = spaceStart + match[1].length;
        if (spaceStart >= nodeStart) {
          formatted += value.slice(cursor, spaceStart - nodeStart) + "\u00a0";
        }
        cursor = Math.min(spaceEnd, nodeEnd) - nodeStart;
        if (spaceEnd > nodeEnd) break;
        match = matches.next().value;
      }

      if (cursor) node.data = formatted + value.slice(cursor);
      if (!match) break;
      nodeStart = nodeEnd;
    }
  }

  document.querySelectorAll(".vr-header, main, .vr-footer, [data-vr-cookie-banner]").forEach((section) => {
    readText(section);
    endRun();
  });
  runs.forEach(bindWords);
})();
