<x-filament-panels::page>
    <x-filament::section>
        <p class="text-sm">En önemli {{ count($graph['nodes']) }} sayfa (toplam {{ number_format($graph['total'], 0, ',', '.') }}; Link Score'a göre) ve aralarındaki iç linkler.
            <strong>Link grafiği</strong>: büyük daire = yüksek Link Score; renk = tıklama derinliği (veya duruma göre). Kenarda kalan, az bağlantılı sayfalar iç link ister.
            <strong>URL ağacı</strong>: sayfalar adres klasörlerine göre. Kırmızı = hata veren veya yüksek önemde sorunu olan sayfa. Daireye gelince adresi görünür, tıklayınca sayfa açılır.</p>
    </x-filament::section>

    <div wire:ignore x-data x-init="
        const data = @js($graph);
        const load = () => window.d3 ? window.srArchitecture(data) : setTimeout(load, 100);
        load();
    ">
        <div class="flex flex-wrap gap-2 mb-3 text-sm">
            <x-filament::button size="sm" color="gray" onclick="srArchitectureShow('graph')">Link grafiği</x-filament::button>
            <x-filament::button size="sm" color="gray" onclick="srArchitectureShow('tree')">URL ağacı</x-filament::button>
            <label class="flex items-center gap-1 ms-4">Renk:
                <select id="sr-color" class="rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:border-gray-700">
                    <option value="depth">Tıklama derinliği</option>
                    <option value="status">Durum / sorun</option>
                </select>
            </label>
        </div>
        <div id="sr-legend" class="text-xs mb-2 opacity-80"></div>
        <div class="rounded-xl ring-1 ring-gray-950/5 dark:ring-white/10 bg-white dark:bg-gray-900 overflow-hidden">
            <svg id="sr-graph" style="width:100%;height:72vh;display:block"></svg>
            <svg id="sr-tree" style="width:100%;height:72vh;display:none"></svg>
        </div>
        <div id="sr-info" class="text-sm mt-2 break-all min-h-5"></div>
    </div>

    <script src="{{ asset('vendor/d3/d3-7.9.0.min.js') }}"></script>
    <script>
        window.srArchitectureShow = (which) => {
            document.getElementById('sr-graph').style.display = which === 'graph' ? 'block' : 'none';
            document.getElementById('sr-tree').style.display = which === 'tree' ? 'block' : 'none';
        };
        window.srArchitecture = (data) => {
            const depthColor = d3.scaleOrdinal().domain([0, 1, 2, 3, 4, 5]).range(['#7c3aed', '#2563eb', '#0891b2', '#16a34a', '#ca8a04', '#dc2626']);
            const statusColor = (n) => n.status >= 400 ? '#dc2626' : (n.status >= 300 ? '#ca8a04' : (n.high > 0 ? '#f97316' : '#16a34a'));
            const info = document.getElementById('sr-info');
            const legend = document.getElementById('sr-legend');
            const mode = () => document.getElementById('sr-color').value;
            const color = (n) => mode() === 'depth' ? depthColor(Math.min(n.depth, 5)) : statusColor(n);
            const setLegend = () => legend.innerHTML = mode() === 'depth'
                ? [0, 1, 2, 3, 4, 5].map(d => `<span style="color:${depthColor(d)}">●</span> ${d === 5 ? '5+' : d}`).join(' &nbsp; ') + ' tık'
                : '<span style="color:#16a34a">●</span> 200, sorunsuz &nbsp; <span style="color:#f97316">●</span> yüksek önemde sorun &nbsp; <span style="color:#ca8a04">●</span> yönlendirme &nbsp; <span style="color:#dc2626">●</span> hata';

            // Link graph
            const svg = d3.select('#sr-graph');
            const width = svg.node().clientWidth || 1000, height = svg.node().clientHeight || 700;
            svg.attr('viewBox', [0, 0, width, height]);
            const g = svg.append('g');
            svg.call(d3.zoom().scaleExtent([0.1, 8]).on('zoom', (e) => g.attr('transform', e.transform)));
            const maxScore = d3.max(data.nodes, n => n.score) || 1;
            const radius = (n) => 3 + 12 * Math.sqrt(n.score / maxScore);
            const nodes = data.nodes.map(n => ({...n}));
            const links = data.links.map(l => ({...l}));
            const link = g.append('g').attr('stroke', '#94a3b8').attr('stroke-opacity', 0.25).selectAll('line').data(links).join('line');
            const node = g.append('g').selectAll('circle').data(nodes).join('circle')
                .attr('r', radius).attr('fill', color).attr('stroke', '#fff').attr('stroke-width', 0.8).style('cursor', 'pointer')
                .on('mouseover', (e, n) => info.textContent = `${n.url} · derinlik ${n.depth} · gelen link ${n.inlinks} · Link Score ${n.score}` + (n.high ? ` · ${n.high} yüksek önemde sorun` : ''))
                .on('click', (e, n) => window.open(n.url, '_blank', 'noopener'))
                .call(d3.drag()
                    .on('start', (e, n) => { if (!e.active) sim.alphaTarget(0.3).restart(); n.fx = n.x; n.fy = n.y; })
                    .on('drag', (e, n) => { n.fx = e.x; n.fy = e.y; })
                    .on('end', (e, n) => { if (!e.active) sim.alphaTarget(0); n.fx = null; n.fy = null; }));
            const sim = d3.forceSimulation(nodes)
                .force('link', d3.forceLink(links).id(n => n.id).distance(40).strength(0.2))
                .force('charge', d3.forceManyBody().strength(-60))
                .force('center', d3.forceCenter(width / 2, height / 2))
                .force('collide', d3.forceCollide().radius(n => radius(n) + 1))
                .on('tick', () => {
                    link.attr('x1', l => l.source.x).attr('y1', l => l.source.y).attr('x2', l => l.target.x).attr('y2', l => l.target.y);
                    node.attr('cx', n => n.x).attr('cy', n => n.y);
                });

            // URL tree (radial)
            const tsvg = d3.select('#sr-tree');
            const tw = width, th = height, r = Math.min(tw, th) / 2 - 80;
            tsvg.attr('viewBox', [-tw / 2, -th / 2, tw, th]);
            const tg = tsvg.append('g');
            tsvg.call(d3.zoom().scaleExtent([0.2, 8]).on('zoom', (e) => tg.attr('transform', e.transform)));
            const root = d3.hierarchy(data.tree);
            d3.tree().size([2 * Math.PI, r]).separation((a, b) => (a.parent === b.parent ? 1 : 2) / a.depth)(root);
            tg.append('g').attr('fill', 'none').attr('stroke', '#94a3b8').attr('stroke-opacity', 0.5).selectAll('path').data(root.links()).join('path')
                .attr('d', d3.linkRadial().angle(d => d.x).radius(d => d.y));
            const treeColor = (d) => !d.data.page ? '#94a3b8' : statusColor(d.data.page);
            tg.append('g').selectAll('circle').data(root.descendants()).join('circle')
                .attr('transform', d => `rotate(${d.x * 180 / Math.PI - 90}) translate(${d.y},0)`)
                .attr('r', d => d.data.page ? 3.5 : 2).attr('fill', treeColor).style('cursor', d => d.data.page ? 'pointer' : 'default')
                .on('mouseover', (e, d) => info.textContent = d.data.page ? d.data.page.url : '/' + d.ancestors().reverse().slice(1).map(a => a.data.name).join('/') + '/ (klasör)')
                .on('click', (e, d) => d.data.page && window.open(d.data.page.url, '_blank', 'noopener'));
            tg.append('g').attr('font-size', 9).attr('fill', 'currentColor').selectAll('text').data(root.descendants().filter(d => d.depth > 0 && d.depth <= 2 && d.children)).join('text')
                .attr('transform', d => `rotate(${d.x * 180 / Math.PI - 90}) translate(${d.y},0) rotate(${d.x >= Math.PI ? 180 : 0})`)
                .attr('dy', '0.31em').attr('x', d => d.x < Math.PI ? 6 : -6).attr('text-anchor', d => d.x < Math.PI ? 'start' : 'end')
                .text(d => d.data.name.length > 24 ? d.data.name.slice(0, 23) + '…' : d.data.name);

            document.getElementById('sr-color').addEventListener('change', () => { node.attr('fill', color); setLegend(); });
            setLegend();
        };
    </script>
</x-filament-panels::page>
