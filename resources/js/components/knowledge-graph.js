export default () => ({
  storageKey: 'journalos_kg_pos',
  nodes: [],
  edges: [],
  scale: 1,
  panX: 0,
  panY: 0,
  isPanning: false,
  panStartX: 0,
  panStartY: 0,
  draggingIdx: null,
  dragStartClientX: 0,
  dragStartClientY: 0,
  dragNodeOriginX: 0,
  dragNodeOriginY: 0,
  dragMoved: false,
  selectedIdx: null,
  selectedNode: null,
  hoveredIdx: null,

  init() {
    const payloadEl = this.$refs.graphPayload;
    if (payloadEl && payloadEl.textContent) {
      try {
        const parsed = JSON.parse(payloadEl.textContent);
        this.storageKey = parsed.storageKey || this.storageKey;
        this.nodes = Array.isArray(parsed.nodes) ? parsed.nodes : [];
        this.edges = Array.isArray(parsed.edges) ? parsed.edges : [];
      } catch (e) {
        this.nodes = [];
        this.edges = [];
      }
    }

    try {
      const saved = JSON.parse(localStorage.getItem(this.storageKey) || '{}');
      for (const n of this.nodes) {
        if (saved[n.key] && Number.isFinite(saved[n.key].x) && Number.isFinite(saved[n.key].y)) {
          n.x = saved[n.key].x;
          n.y = saved[n.key].y;
        }
      }
    } catch (e) {}
  },

  savePositions() {
    try {
      const saved = JSON.parse(localStorage.getItem(this.storageKey) || '{}');
      for (const n of this.nodes) {
        saved[n.key] = {
          x: Math.round(n.x * 10) / 10,
          y: Math.round(n.y * 10) / 10,
        };
      }
      localStorage.setItem(this.storageKey, JSON.stringify(saved));
    } catch (e) {}
  },

  nodeX(idx) {
    return this.nodes[idx] ? this.nodes[idx].x : 450;
  },

  nodeY(idx) {
    return this.nodes[idx] ? this.nodes[idx].y : 280;
  },

  nodeTransform(idx) {
    const n = this.nodes[idx];
    return n ? `translate(${n.x}, ${n.y})` : 'translate(450, 280)';
  },

  isEdgeHighlighted(edgeIdx) {
    const e = this.edges[edgeIdx];
    if (!e) return false;
    const activeIdx = this.hoveredIdx !== null ? this.hoveredIdx : this.selectedIdx;
    return activeIdx !== null && (e.source_idx === activeIdx || e.target_idx === activeIdx);
  },

  edgeStroke(edgeIdx) {
    const e = this.edges[edgeIdx];
    if (!e) return '#64748b';
    if (this.isEdgeHighlighted(edgeIdx)) return '#38bdf8';
    return e.is_confirmed ? '#6366f1' : '#64748b';
  },

  edgeWidth(edgeIdx) {
    const e = this.edges[edgeIdx];
    if (!e) return 1.2;
    return this.isEdgeHighlighted(edgeIdx) ? e.stroke_width + 1.4 : e.stroke_width;
  },

  edgeOpacity(edgeIdx) {
    return this.isEdgeHighlighted(edgeIdx) ? 1 : 0.72;
  },

  selectedConnections() {
    if (this.selectedIdx === null) return [];
    return this.edges
      .filter((e) => e.source_idx === this.selectedIdx || e.target_idx === this.selectedIdx)
      .slice(0, 10);
  },

  selectNode(idx) {
    if (idx === null || !this.nodes[idx]) {
      this.selectedIdx = null;
      this.selectedNode = null;
      return;
    }
    this.selectedIdx = idx;
    this.selectedNode = this.nodes[idx];
  },

  focusNode(idx) {
    const n = this.nodes[idx];
    if (n && n.focus_url) {
      window.location.href = n.focus_url;
    }
  },

  svgUnitsPerPixel() {
    const svg = this.$refs.graphSvg;
    if (!svg) return { rx: 1, ry: 1 };
    const rect = svg.getBoundingClientRect();
    return {
      rx: 900 / Math.max(1, rect.width),
      ry: 560 / Math.max(1, rect.height),
    };
  },

  zoomBy(factor, pivotSvgX = 450, pivotSvgY = 280) {
    const nextScale = Math.min(4.5, Math.max(0.25, Math.round(this.scale * factor * 100) / 100));
    const ratio = nextScale / this.scale;
    this.panX = pivotSvgX - (pivotSvgX - this.panX) * ratio;
    this.panY = pivotSvgY - (pivotSvgY - this.panY) * ratio;
    this.scale = nextScale;
  },

  onWheel(e) {
    const svg = this.$refs.graphSvg;
    if (!svg) return;
    const rect = svg.getBoundingClientRect();
    const pivotX = ((e.clientX - rect.left) / Math.max(1, rect.width)) * 900;
    const pivotY = ((e.clientY - rect.top) / Math.max(1, rect.height)) * 560;
    const factor = e.deltaY < 0 ? 1.14 : 0.88;
    this.zoomBy(factor, pivotX, pivotY);
  },

  startPan(e) {
    if (e.button && e.button !== 0) return;
    if (this.draggingIdx !== null) return;
    this.isPanning = true;
    this.panStartX = e.clientX;
    this.panStartY = e.clientY;
    this.$refs.graphSvg?.setPointerCapture?.(e.pointerId);
  },

  startNodeDrag(e, idx) {
    if (e.button && e.button !== 0) return;
    const node = this.nodes[idx];
    if (!node) return;
    e.preventDefault();
    this.draggingIdx = idx;
    this.dragStartClientX = e.clientX;
    this.dragStartClientY = e.clientY;
    this.dragNodeOriginX = node.x;
    this.dragNodeOriginY = node.y;
    this.dragMoved = false;
    this.$refs.graphSvg?.setPointerCapture?.(e.pointerId);
  },

  onPointerMove(e) {
    const { rx, ry } = this.svgUnitsPerPixel();
    if (this.draggingIdx !== null && this.nodes[this.draggingIdx]) {
      const dxPx = e.clientX - this.dragStartClientX;
      const dyPx = e.clientY - this.dragStartClientY;
      if (Math.abs(dxPx) > 3 || Math.abs(dyPx) > 3) {
        this.dragMoved = true;
      }
      const target = this.nodes[this.draggingIdx];
      target.x = this.dragNodeOriginX + (dxPx * rx) / this.scale;
      target.y = this.dragNodeOriginY + (dyPx * ry) / this.scale;
      return;
    }
    if (this.isPanning) {
      const dx = (e.clientX - this.panStartX) * rx;
      const dy = (e.clientY - this.panStartY) * ry;
      this.panX += dx;
      this.panY += dy;
      this.panStartX = e.clientX;
      this.panStartY = e.clientY;
    }
  },

  endInteraction(e = null) {
    if (e && e.pointerId !== undefined) {
      try {
        if (this.$refs.graphSvg?.hasPointerCapture?.(e.pointerId)) {
          this.$refs.graphSvg.releasePointerCapture(e.pointerId);
        }
      } catch (err) {}
    }

    if (this.draggingIdx !== null) {
      const idx = this.draggingIdx;
      const wasMoved = this.dragMoved;
      this.draggingIdx = null;
      if (wasMoved) {
        this.savePositions();
      } else {
        this.selectNode(idx);
      }
    }
    this.isPanning = false;
  },

  resetView() {
    this.scale = 1;
    this.panX = 0;
    this.panY = 0;
  },

  resetNodePositions() {
    for (const n of this.nodes) {
      n.x = n.default_x;
      n.y = n.default_y;
    }
    try {
      localStorage.removeItem(this.storageKey);
    } catch (e) {}
    this.resetView();
  },
});
