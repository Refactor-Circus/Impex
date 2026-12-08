import { t as e } from "./ImpexFlash-0zPnKlOX.js";
import { t } from "./ImpexState-C2BI291k.js";
import { S as n, g as r, p as i, w as a, y as o } from "./shared-_UUfUMm3.js";
import { AtriumDetails as s, AtriumIntegrationScreen as c, AtriumPageHeader as l, integrationData as u } from "@refactor-circus/atrium";
import { UAlert as d, UBadge as f, UButton as p, UCard as m, UFormField as ee, UInput as h, ULink as te, USwitch as g, UTable as _, UTextarea as v } from "@refactor-circus/atrium/ui";
import { Fragment as y, computed as b, createBlock as x, createCommentVNode as S, createElementBlock as C, createElementVNode as w, createSlots as T, createTextVNode as E, createVNode as D, defineComponent as O, isRef as ne, markRaw as k, mergeModels as A, nextTick as j, normalizeClass as re, openBlock as M, reactive as N, ref as P, renderList as F, resolveComponent as I, toDisplayString as L, unref as R, useModel as ie, useTemplateRef as ae, vShow as oe, watch as z, withCtx as B, withDirectives as se } from "vue";
import { useI18n as V } from "vue-i18n";
import { useRoute as ce } from "vue-router";
// src/components/editor/csvDocument.ts
var H = [
	",",
	";",
	"	",
	"|"
];
function U(e) {
	let t = /* @__PURE__ */ new Map(), n = !1;
	for (let r of e) if (r === "\"") n = !n;
	else if (!n && (r === "\n" || r === "\r")) break;
	else !n && H.includes(r) && t.set(r, (t.get(r) ?? 0) + 1);
	let [r] = [...t.entries()].sort((e, t) => t[1] - e[1]);
	return r?.[0] ?? null;
}
function le(e, t) {
	let n = [], r = [], i = 0;
	for (; i <= e.length;) {
		let a = "", o = !1;
		if (e[i] === "\"") for (o = !0, i++;;) {
			if (i >= e.length) return null;
			if (e[i] === "\"") {
				if (e[i + 1] === "\"") {
					a += "\"", i += 2;
					continue;
				}
				i++;
				break;
			}
			a += e[i], i++;
		}
		for (; i < e.length && e[i] !== t && e[i] !== "\n" && e[i] !== "\r";) a += e[i], i++;
		if (r.push({
			value: a,
			quoted: o
		}), e[i] === t) i++;
		else if (n.push(r), r = [], i >= e.length || (i += e[i] === "\r" && e[i + 1] === "\n" ? 2 : 1, i >= e.length)) break;
	}
	return n;
}
function W(e) {
	if (e.trim() === "" || /^\s*[{[<]/.test(e)) return null;
	let t = U(e);
	if (t === null) return null;
	let n = le(e, t);
	if (n === null || n.length < 2) return null;
	let [r, ...i] = n;
	if (r.length < 2 || i.some((e) => e.length !== r.length)) return null;
	let a = n.flat();
	return {
		source: e,
		delimiter: t,
		eol: e.includes("\r\n") ? "\r\n" : e.includes("\r") && !e.includes("\n") ? "\r" : "\n",
		trailingEol: /[\r\n]$/.test(e),
		allQuoted: a.every((e) => e.quoted),
		header: r,
		rows: i
	};
}
function G(e, t) {
	let n = e.value.includes(t.delimiter) || /["\r\n]/.test(e.value);
	return e.quoted || t.allQuoted || n ? `"${e.value.replaceAll("\"", "\"\"")}"` : e.value;
}
function K(e) {
	return JSON.stringify([e.header, ...e.rows].map((e) => e.map((e) => e.value)));
}
function ue(e, t) {
	let n = t ?? W(e.source);
	return n !== null && K(n) === K(e) ? e.source : [e.header, ...e.rows].map((t) => t.map((t) => G(t, e)).join(e.delimiter)).join(e.eol) + (e.trailingEol ? e.eol : "");
}
function q(e) {
	return e.header.map(() => ({
		value: "",
		quoted: !1
	}));
}
// src/components/editor/jsonDocument.ts
var J = /^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?$/, de = class {
	text;
	at = 0;
	constructor(e) {
		this.text = e;
	}
	document() {
		this.space();
		let e = this.value();
		if (this.space(), this.at !== this.text.length) throw SyntaxError(`Unexpected text at ${this.at}`);
		return e;
	}
	space() {
		for (; this.at < this.text.length && " 	\r\n".includes(this.text[this.at]);) this.at++;
	}
	expect(e) {
		if (this.text[this.at] !== e) throw SyntaxError(`Expected ${e} at ${this.at}`);
		this.at++;
	}
	value() {
		let e = this.text[this.at];
		if (e === "{") return this.object();
		if (e === "[") return this.array();
		if (e === "\"") {
			let e = this.string();
			return {
				kind: "string",
				value: JSON.parse(e),
				raw: e
			};
		}
		for (let [e, t] of [
			["true", {
				kind: "boolean",
				value: !0
			}],
			["false", {
				kind: "boolean",
				value: !1
			}],
			["null", { kind: "null" }]
		]) if (this.text.startsWith(e, this.at)) return this.at += e.length, { ...t };
		let t = /^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?/.exec(this.text.slice(this.at, this.at + 64));
		if (t === null || t[0] === "" || t[0] === "-") throw SyntaxError(`Unexpected ${e ?? "end"} at ${this.at}`);
		return this.at += t[0].length, {
			kind: "number",
			raw: t[0]
		};
	}
	string() {
		let e = this.at;
		for (this.expect("\""); this.at < this.text.length && this.text[this.at] !== "\"";) this.at += this.text[this.at] === "\\" ? 2 : 1;
		return this.expect("\""), this.text.slice(e, this.at);
	}
	object() {
		this.expect("{"), this.space();
		let e = [];
		if (this.text[this.at] === "}") return this.at++, {
			kind: "object",
			entries: e
		};
		for (;;) {
			this.space();
			let t = this.string();
			if (this.space(), this.expect(":"), this.space(), e.push({
				key: JSON.parse(t),
				rawKey: t,
				value: this.value()
			}), this.space(), this.text[this.at] === ",") this.at++;
			else return this.expect("}"), {
				kind: "object",
				entries: e
			};
		}
	}
	array() {
		this.expect("["), this.space();
		let e = [];
		if (this.text[this.at] === "]") return this.at++, {
			kind: "array",
			items: e
		};
		for (;;) if (this.space(), e.push(this.value()), this.space(), this.text[this.at] === ",") this.at++;
		else return this.expect("]"), {
			kind: "array",
			items: e
		};
	}
};
function fe(e) {
	let t = e.includes("\r\n") ? "\r\n" : "\n", n = /^\s*/.exec(e)[0], r = /\s*$/.exec(e)[0], i = e.trim(), a = /[\r\n]/.test(i), o = /"\s*(:[ \t]*)/.exec(i)?.[1] ?? (a ? ": " : ":");
	return a ? {
		indent: /\r?\n([ \t]+)\S/.exec(i)?.[1] ?? "  ",
		colon: o,
		comma: ",",
		eol: t,
		leading: n,
		trailing: r
	} : {
		indent: null,
		colon: o,
		comma: `,${/,([ \t]*)["{[\dtfn-]/.exec(i)?.[1] ?? ""}`,
		eol: t,
		leading: n,
		trailing: r
	};
}
function Y(e) {
	try {
		return {
			source: e,
			style: fe(e),
			root: new de(e).document()
		};
	} catch {
		return null;
	}
}
function pe(e, t) {
	return t && e.raw !== void 0 && JSON.parse(e.raw) === e.value ? e.raw : JSON.stringify(e.value);
}
function me(e, t) {
	return t && e.rawKey !== void 0 && JSON.parse(e.rawKey) === e.key ? e.rawKey : JSON.stringify(e.key);
}
function he(e, t, n, r) {
	switch (e.kind) {
		case "string": return pe(e, r);
		case "number": return e.raw;
		case "boolean": return e.value ? "true" : "false";
		case "null": return "null";
	}
	let i = e.kind === "object" ? e.entries.map((e) => `${me(e, r)}${t.colon}${he(e.value, t, n + 1, r)}`) : e.items.map((e) => he(e, t, n + 1, r)), [a, o] = e.kind === "object" ? ["{", "}"] : ["[", "]"];
	if (i.length === 0) return a + o;
	if (t.indent === null) return a + i.join(t.comma) + o;
	let s = t.eol + t.indent.repeat(n + 1);
	return a + s + i.join(`,${s}`) + t.eol + t.indent.repeat(n) + o;
}
var ge = {
	indent: null,
	colon: ":",
	comma: ",",
	eol: "\n",
	leading: "",
	trailing: ""
};
function X(e) {
	return he(e, ge, 0, !1);
}
function _e(e, t) {
	let n = t ?? Y(e.source)?.root;
	return n !== void 0 && X(n) === X(e.root) ? e.source : e.style.leading + he(e.root, e.style, 0, !0) + e.style.trailing;
}
function Z(e) {
	return e.kind !== "object" && e.kind !== "array";
}
function ve(e) {
	return e.kind === "array" && e.items.length > 0 && e.items.every((e) => e.kind === "object");
}
function ye(e) {
	let t = [];
	for (let n of e) if (n.kind === "object") for (let e of n.entries) t.includes(e.key) || t.push(e.key);
	return t;
}
function be(e, t) {
	return e.kind === "object" ? e.entries.find((e) => e.key === t) : void 0;
}
function xe(e) {
	switch (e?.kind) {
		case "number": return {
			kind: "number",
			raw: "0"
		};
		case "boolean": return {
			kind: "boolean",
			value: !1
		};
		case "null": return { kind: "null" };
		case "object": return {
			kind: "object",
			entries: e.entries.map((e) => ({
				key: e.key,
				value: xe(e.value)
			}))
		};
		case "array": return {
			kind: "array",
			items: []
		};
		default: return {
			kind: "string",
			value: ""
		};
	}
}
function Se(e) {
	return {
		kind: "object",
		entries: ye(e).map((t) => ({
			key: t,
			value: xe(e.map((e) => be(e, t)?.value).find((e) => e !== void 0))
		}))
	};
}
function Ce(e) {
	return 1 + (e.kind === "object" ? e.entries.reduce((e, t) => e + Ce(t.value), 0) : e.kind === "array" ? e.items.reduce((e, t) => e + Ce(t), 0) : 0);
}
function we(e, t, n) {
	let r = t + n;
	if (t < 0 || t >= e.length || r < 0 || r >= e.length) return;
	let [i] = e.splice(t, 1);
	e.splice(r, 0, i);
}
// src/components/editor/ImpexCsvGrid.vue?vue&type=script&setup=true&lang.ts
var Te = {
	class: "space-y-2",
	"data-testid": "impex-csv-grid"
}, Ee = { class: "flex gap-1" }, De = /* @__PURE__ */ O({
	__name: "ImpexCsvGrid",
	props: { document: {} },
	setup(e) {
		let t = e, { t: n } = V(), r = b(() => [...t.document.header.map((e, t) => ({
			id: `c${t}`,
			header: e.value || n("impex.editor.column", { number: t + 1 })
		})), {
			id: "actions",
			header: n("impex.editor.row_actions")
		}]), i = b(() => [...t.document.rows]);
		function a(e) {
			return t.document.header[e]?.value || n("impex.editor.column", { number: e + 1 });
		}
		function o(e, n, r) {
			let i = t.document.rows[e]?.[n];
			i !== void 0 && (i.value = String(r ?? ""));
		}
		function s() {
			t.document.rows.push(q(t.document));
		}
		function c(e) {
			t.document.rows.splice(e, 1);
		}
		function l(e, n) {
			we(t.document.rows, e, n);
		}
		return (t, u) => {
			let d = h, f = p, m = _;
			return M(), C("div", Te, [D(m, {
				data: R(i),
				columns: R(r),
				class: "rounded-md border border-default"
			}, T({
				"actions-cell": B(({ row: t }) => [w("div", Ee, [
					D(f, {
						size: "xs",
						variant: "ghost",
						color: "neutral",
						icon: "i-lucide-arrow-up",
						disabled: t.index === 0,
						"aria-label": R(n)("impex.editor.move_row_up", { row: t.index + 1 }),
						"data-testid": `impex-csv-${t.index + 1}-up`,
						onClick: (e) => l(t.index, -1)
					}, null, 8, [
						"disabled",
						"aria-label",
						"data-testid",
						"onClick"
					]),
					D(f, {
						size: "xs",
						variant: "ghost",
						color: "neutral",
						icon: "i-lucide-arrow-down",
						disabled: t.index === e.document.rows.length - 1,
						"aria-label": R(n)("impex.editor.move_row_down", { row: t.index + 1 }),
						"data-testid": `impex-csv-${t.index + 1}-down`,
						onClick: (e) => l(t.index, 1)
					}, null, 8, [
						"disabled",
						"aria-label",
						"data-testid",
						"onClick"
					]),
					D(f, {
						size: "xs",
						variant: "ghost",
						color: "error",
						icon: "i-lucide-trash-2",
						"aria-label": R(n)("impex.editor.delete_row", { row: t.index + 1 }),
						"data-testid": `impex-csv-${t.index + 1}-delete`,
						onClick: (e) => c(t.index)
					}, null, 8, [
						"aria-label",
						"data-testid",
						"onClick"
					])
				])]),
				_: 2
			}, [F(e.document.header, (t, r) => ({
				name: `c${r}-cell`,
				fn: B(({ row: t }) => [D(d, {
					"model-value": e.document.rows[t.index]?.[r]?.value ?? "",
					class: "min-w-24",
					"aria-label": R(n)("impex.editor.cell", {
						row: t.index + 1,
						column: a(r)
					}),
					"data-testid": `impex-csv-${t.index + 1}-${r + 1}`,
					"onUpdate:modelValue": (e) => o(t.index, r, e)
				}, null, 8, [
					"model-value",
					"aria-label",
					"data-testid",
					"onUpdate:modelValue"
				])])
			}))]), 1032, ["data", "columns"]), D(f, {
				size: "xs",
				variant: "outline",
				icon: "i-lucide-plus",
				"data-testid": "impex-csv-add",
				onClick: s
			}, {
				default: B(() => [E(L(R(n)("impex.editor.add_row")), 1)]),
				_: 1
			})]);
		};
	}
}), Oe = { class: "min-w-0" }, ke = {
	key: 0,
	class: "mt-1 text-xs text-error"
}, Ae = /* @__PURE__ */ O({
	__name: "ImpexJsonScalar",
	props: {
		node: {},
		label: {},
		testid: {}
	},
	setup(e) {
		let t = e, { t: n } = V(), r = b(() => t.node.kind === "number" && !J.test(t.node.raw));
		function i(e) {
			t.node.kind === "string" && (t.node.value = String(e ?? ""));
		}
		function a(e) {
			t.node.kind === "number" && (t.node.raw = String(e ?? "").trim());
		}
		function o(e) {
			t.node.kind === "boolean" && (t.node.value = e === !0);
		}
		return (t, s) => {
			let c = v, l = h, u = g, d = f;
			return M(), C("div", Oe, [e.node.kind === "string" && /[\r\n]/.test(e.node.value) ? (M(), x(c, {
				key: 0,
				"model-value": e.node.value,
				autoresize: "",
				rows: 2,
				class: "w-full",
				"aria-label": e.label,
				"data-testid": e.testid,
				"onUpdate:modelValue": i
			}, null, 8, [
				"model-value",
				"aria-label",
				"data-testid"
			])) : e.node.kind === "string" ? (M(), x(l, {
				key: 1,
				"model-value": e.node.value,
				class: "w-full",
				"aria-label": e.label,
				"data-testid": e.testid,
				"onUpdate:modelValue": i
			}, null, 8, [
				"model-value",
				"aria-label",
				"data-testid"
			])) : e.node.kind === "number" ? (M(), C(y, { key: 2 }, [D(l, {
				"model-value": e.node.raw,
				inputmode: "decimal",
				class: "w-full",
				color: R(r) ? "error" : void 0,
				"aria-label": e.label,
				"aria-invalid": R(r),
				"data-testid": e.testid,
				"onUpdate:modelValue": a
			}, null, 8, [
				"model-value",
				"color",
				"aria-label",
				"aria-invalid",
				"data-testid"
			]), R(r) ? (M(), C("p", ke, L(R(n)("impex.editor.not_a_number")), 1)) : S("", !0)], 64)) : e.node.kind === "boolean" ? (M(), x(u, {
				key: 3,
				"model-value": e.node.value,
				label: e.node.value ? "true" : "false",
				"aria-label": e.label,
				"data-testid": e.testid,
				"onUpdate:modelValue": o
			}, null, 8, [
				"model-value",
				"label",
				"aria-label",
				"data-testid"
			])) : (M(), x(d, {
				key: 4,
				color: "neutral",
				variant: "subtle",
				class: "font-mono",
				"data-testid": e.testid
			}, {
				default: B(() => [...s[0] ||= [E("null", -1)]]),
				_: 1
			}, 8, ["data-testid"]))]);
		};
	}
}), je = ["data-testid"], Me = { class: "flex gap-1" }, Ne = ["aria-label", "data-testid"], Pe = { class: "flex items-center justify-between gap-2" }, Fe = { class: "text-sm font-medium" }, Ie = /* @__PURE__ */ O({
	__name: "ImpexJsonTable",
	props: {
		node: {},
		path: {}
	},
	setup(e) {
		let t = e, { t: n } = V(), r = b(() => ye(t.node.items)), i = b(() => [...r.value.map((e, t) => ({
			id: `c${t}`,
			header: e
		})), {
			id: "actions",
			header: n("impex.editor.row_actions")
		}]), a = b(() => [...t.node.items]), o = P(null), s = b(() => `impex-json-${(t.path || "root").replace(/\s+/g, "-")}`);
		function c(e, n) {
			let r = t.node.items[e];
			return r === void 0 ? void 0 : be(r, n)?.value;
		}
		function l(e, t) {
			let n = c(e, t);
			return n !== void 0 && Z(n) ? n : void 0;
		}
		function u(e, t) {
			let r = c(e, t);
			return r?.kind === "array" ? n("impex.editor.items", { count: r.items.length }) : n("impex.editor.fields", { count: r?.kind === "object" ? r.entries.length : 0 });
		}
		function d(e, t) {
			return n("impex.editor.cell", {
				row: e + 1,
				column: t
			});
		}
		function f(e, n) {
			let r = t.node.items[e], i = t.node.items.map((e) => be(e, n)?.value).find((e) => e !== void 0);
			r?.kind === "object" && r.entries.push({
				key: n,
				value: xe(i)
			});
		}
		function m(e, t) {
			o.value = {
				row: e,
				key: t
			};
		}
		function ee() {
			o.value = null;
		}
		function h() {
			t.node.items.push(Se(t.node.items));
		}
		function te(e) {
			o.value = null, t.node.items.splice(e, 1);
		}
		function g(e, n) {
			o.value = null, we(t.node.items, e, n);
		}
		let v = b(() => o.value === null ? void 0 : c(o.value.row, o.value.key));
		return (t, y) => {
			let b = p, O = _;
			return M(), C("div", {
				class: "space-y-2",
				"data-testid": `${R(s)}-table`
			}, [
				D(O, {
					data: R(a),
					columns: R(i),
					class: "rounded-md border border-default"
				}, T({
					"actions-cell": B(({ row: t }) => [w("div", Me, [
						D(b, {
							size: "xs",
							variant: "ghost",
							color: "neutral",
							icon: "i-lucide-arrow-up",
							disabled: t.index === 0,
							"aria-label": R(n)("impex.editor.move_row_up", { row: t.index + 1 }),
							"data-testid": `${R(s)}-${t.index + 1}-up`,
							onClick: (e) => g(t.index, -1)
						}, null, 8, [
							"disabled",
							"aria-label",
							"data-testid",
							"onClick"
						]),
						D(b, {
							size: "xs",
							variant: "ghost",
							color: "neutral",
							icon: "i-lucide-arrow-down",
							disabled: t.index === e.node.items.length - 1,
							"aria-label": R(n)("impex.editor.move_row_down", { row: t.index + 1 }),
							"data-testid": `${R(s)}-${t.index + 1}-down`,
							onClick: (e) => g(t.index, 1)
						}, null, 8, [
							"disabled",
							"aria-label",
							"data-testid",
							"onClick"
						]),
						D(b, {
							size: "xs",
							variant: "ghost",
							color: "error",
							icon: "i-lucide-trash-2",
							"aria-label": R(n)("impex.editor.delete_row", { row: t.index + 1 }),
							"data-testid": `${R(s)}-${t.index + 1}-delete`,
							onClick: (e) => te(t.index)
						}, null, 8, [
							"aria-label",
							"data-testid",
							"onClick"
						])
					])]),
					_: 2
				}, [F(R(r), (e, t) => ({
					name: `c${t}-cell`,
					fn: B(({ row: t }) => [l(t.index, e) ? (M(), x(Ae, {
						key: 0,
						node: l(t.index, e),
						label: d(t.index, e),
						testid: `${R(s)}-${t.index + 1}-${e}`
					}, null, 8, [
						"node",
						"label",
						"testid"
					])) : c(t.index, e) ? (M(), x(b, {
						key: 1,
						size: "xs",
						variant: "outline",
						icon: "i-lucide-pencil",
						"aria-label": R(n)("impex.editor.open_cell", {
							row: t.index + 1,
							column: e
						}),
						"data-testid": `${R(s)}-${t.index + 1}-${e}-open`,
						onClick: (n) => m(t.index, e)
					}, {
						default: B(() => [E(L(u(t.index, e)), 1)]),
						_: 2
					}, 1032, [
						"aria-label",
						"data-testid",
						"onClick"
					])) : (M(), x(b, {
						key: 2,
						size: "xs",
						variant: "ghost",
						color: "neutral",
						icon: "i-lucide-plus",
						"aria-label": R(n)("impex.editor.add_cell", {
							row: t.index + 1,
							column: e
						}),
						"data-testid": `${R(s)}-${t.index + 1}-${e}-add`,
						onClick: (n) => f(t.index, e)
					}, null, 8, [
						"aria-label",
						"data-testid",
						"onClick"
					]))])
				}))]), 1032, ["data", "columns"]),
				D(b, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-plus",
					"data-testid": `${R(s)}-add`,
					onClick: h
				}, {
					default: B(() => [E(L(R(n)("impex.editor.add_row")), 1)]),
					_: 1
				}, 8, ["data-testid"]),
				R(o) && R(v) ? (M(), C("section", {
					key: 0,
					class: "space-y-3 rounded-md border border-default p-3",
					"aria-label": R(n)("impex.editor.nested_title", {
						row: R(o).row + 1,
						column: R(o).key
					}),
					"data-testid": `${R(s)}-nested`
				}, [w("div", Pe, [w("h3", Fe, L(R(n)("impex.editor.nested_title", {
					row: R(o).row + 1,
					column: R(o).key
				})), 1), D(b, {
					size: "xs",
					variant: "ghost",
					icon: "i-lucide-x",
					"data-testid": `${R(s)}-nested-close`,
					onClick: ee
				}, {
					default: B(() => [E(L(R(n)("impex.editor.close")), 1)]),
					_: 1
				}, 8, ["data-testid"])]), D(Ge, {
					node: R(v),
					path: `${e.path}${e.path === "" ? "" : " "}row ${R(o).row + 1} ${R(o).key}`
				}, null, 8, ["node", "path"])], 8, Ne)) : S("", !0)
			], 8, je);
		};
	}
}), Le = ["data-testid"], Re = {
	key: 0,
	class: "text-sm text-muted"
}, ze = {
	key: 1,
	class: "rounded-md border border-default"
}, Be = { class: "text-xs font-normal text-muted" }, Ve = {
	key: 0,
	class: "border-t border-default p-3"
}, He = ["data-testid"], Ue = {
	key: 0,
	class: "text-sm text-muted"
}, We = { class: "w-8 shrink-0 pt-1.5 text-right text-xs text-muted" }, Ge = /* @__PURE__ */ O({
	__name: "ImpexJsonNode",
	props: {
		node: {},
		path: {}
	},
	setup(e) {
		let t = e, { t: n } = V(), r = N(/* @__PURE__ */ new Set());
		function i(e) {
			return t.path === "" ? e : `${t.path}.${e}`;
		}
		function a(e) {
			return `${t.path === "" ? "" : `${t.path} `}item ${e + 1}`;
		}
		function o(e) {
			r.has(e) ? r.delete(e) : r.add(e);
		}
		function s() {
			t.node.kind === "array" && t.node.items.push(xe(t.node.items[0]));
		}
		function c(e) {
			t.node.kind === "array" && t.node.items.splice(e, 1);
		}
		function l(e, n) {
			t.node.kind === "array" && we(t.node.items, e, n);
		}
		function u(e) {
			return `impex-json-${e.replace(/\s+/g, "-")}`;
		}
		return (t, d) => {
			let f = ee, m = p, h = I("ImpexJsonNode", !0);
			return R(Z)(e.node) ? (M(), x(Ae, {
				key: 0,
				node: e.node,
				label: e.path || R(n)("impex.editor.value"),
				testid: u(e.path || "value")
			}, null, 8, [
				"node",
				"label",
				"testid"
			])) : e.node.kind === "object" ? (M(), C("div", {
				key: 1,
				class: "space-y-3",
				"data-testid": u(e.path || "root")
			}, [e.node.entries.length === 0 ? (M(), C("p", Re, L(R(n)("impex.editor.empty_object")), 1)) : S("", !0), (M(!0), C(y, null, F(e.node.entries, (e) => (M(), C("div", { key: e.key }, [R(Z)(e.value) ? (M(), x(f, {
				key: 0,
				label: e.key,
				name: i(e.key)
			}, {
				default: B(() => [D(Ae, {
					node: e.value,
					label: i(e.key),
					testid: u(i(e.key))
				}, null, 8, [
					"node",
					"label",
					"testid"
				])]),
				_: 2
			}, 1032, ["label", "name"])) : (M(), C("section", ze, [D(m, {
				variant: "ghost",
				color: "neutral",
				block: "",
				class: "justify-start font-medium",
				icon: R(r).has(i(e.key)) ? "i-lucide-chevron-right" : "i-lucide-chevron-down",
				"aria-expanded": !R(r).has(i(e.key)),
				"data-testid": `${u(i(e.key))}-toggle`,
				onClick: (t) => o(i(e.key))
			}, {
				default: B(() => [E(L(e.key) + " ", 1), w("span", Be, L(e.value.kind === "array" ? R(n)("impex.editor.items", { count: e.value.items.length }) : R(n)("impex.editor.fields", { count: e.value.kind === "object" ? e.value.entries.length : 0 })), 1)]),
				_: 2
			}, 1032, [
				"icon",
				"aria-expanded",
				"data-testid",
				"onClick"
			]), R(r).has(i(e.key)) ? S("", !0) : (M(), C("div", Ve, [D(h, {
				node: e.value,
				path: i(e.key)
			}, null, 8, ["node", "path"])]))]))]))), 128))], 8, Le)) : e.node.kind === "array" && R(ve)(e.node) ? (M(), x(Ie, {
				key: 2,
				node: e.node,
				path: e.path
			}, null, 8, ["node", "path"])) : e.node.kind === "array" ? (M(), C("div", {
				key: 3,
				class: "space-y-2",
				"data-testid": u(e.path || "root")
			}, [
				e.node.items.length === 0 ? (M(), C("p", Ue, L(R(n)("impex.editor.empty_list")), 1)) : S("", !0),
				(M(!0), C(y, null, F(e.node.items, (t, r) => (M(), C("div", {
					key: r,
					class: "flex items-start gap-2"
				}, [
					w("span", We, L(r + 1), 1),
					w("div", { class: re(["min-w-0 flex-1", R(Z)(t) ? "" : "rounded-md border border-default p-3"]) }, [D(h, {
						node: t,
						path: a(r)
					}, null, 8, ["node", "path"])], 2),
					D(m, {
						size: "xs",
						variant: "ghost",
						color: "neutral",
						icon: "i-lucide-arrow-up",
						disabled: r === 0,
						"aria-label": R(n)("impex.editor.move_item_up", { number: r + 1 }),
						"data-testid": `${u(a(r))}-up`,
						onClick: (e) => l(r, -1)
					}, null, 8, [
						"disabled",
						"aria-label",
						"data-testid",
						"onClick"
					]),
					D(m, {
						size: "xs",
						variant: "ghost",
						color: "neutral",
						icon: "i-lucide-arrow-down",
						disabled: r === e.node.items.length - 1,
						"aria-label": R(n)("impex.editor.move_item_down", { number: r + 1 }),
						"data-testid": `${u(a(r))}-down`,
						onClick: (e) => l(r, 1)
					}, null, 8, [
						"disabled",
						"aria-label",
						"data-testid",
						"onClick"
					]),
					D(m, {
						size: "xs",
						variant: "ghost",
						color: "error",
						icon: "i-lucide-trash-2",
						"aria-label": R(n)("impex.editor.remove_item", { number: r + 1 }),
						"data-testid": `${u(a(r))}-remove`,
						onClick: (e) => c(r)
					}, null, 8, [
						"aria-label",
						"data-testid",
						"onClick"
					])
				]))), 128)),
				D(m, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-plus",
					"data-testid": `${u(e.path || "root")}-add`,
					onClick: s
				}, {
					default: B(() => [E(L(R(n)("impex.editor.add_item")), 1)]),
					_: 1
				}, 8, ["data-testid"])
			], 8, He)) : S("", !0);
		};
	}
});
// src/components/editor/lineEditor.ts
function Q(e) {
	return e.split(/\r\n|\n|\r/);
}
function Ke(e) {
	return e.join("\n");
}
function qe(e, t) {
	return Q(e.slice(0, Math.max(0, Math.min(t, e.length)))).length - 1;
}
function Je(e, t) {
	return e.slice(0, Math.max(0, t)).reduce((e, t) => e + t.length + 1, 0);
}
function Ye(e, t, n = "") {
	let r = Math.max(-1, Math.min(t, e.length - 1)) + 1;
	return [
		...e.slice(0, r),
		n,
		...e.slice(r)
	];
}
function Xe(e, t) {
	if (t < 0 || t >= e.length) return [...e];
	let n = [...e.slice(0, t), ...e.slice(t + 1)];
	return n.length === 0 ? [""] : n;
}
function Ze(e, t, n) {
	let r = Math.max(0, Math.min(e.length - 1, t + n));
	if (t < 0 || t >= e.length || r === t) return [...e];
	let i = [...e], [a] = i.splice(t, 1);
	return i.splice(r, 0, a), i;
}
var Qe = 4e3;
function $e(e, t) {
	let n = 0;
	for (; n < e.length && n < t.length && e[n] === t[n];) n++;
	let r = 0;
	for (; r < e.length - n && r < t.length - n && e[e.length - 1 - r] === t[t.length - 1 - r];) r++;
	let i = (t, n, r) => e.slice(t, n).map((e, n) => ({
		kind: "same",
		text: e,
		before: t + n + 1,
		after: t + n + 1 + r
	})), a = et(e.slice(n, e.length - r), t.slice(n, t.length - r), n);
	return [
		...i(0, n, 0),
		...a,
		...i(e.length - r, e.length, t.length - e.length)
	];
}
function et(e, t, n) {
	let r = e.length, i = t.length, a = r + i;
	if (a === 0) return [];
	let o = () => [...e.map((e, t) => ({
		kind: "removed",
		text: e,
		before: n + t + 1,
		after: null
	})), ...t.map((e, t) => ({
		kind: "added",
		text: e,
		before: null,
		after: n + t + 1
	}))], s = /* @__PURE__ */ new Map([[1, 0]]), c = [], l = !1;
	for (let n = 0; n <= Math.min(a, Qe) && !l; n++) {
		c.push(new Map(s));
		for (let a = -n; a <= n; a += 2) {
			let o = a === -n || a !== n && (s.get(a - 1) ?? -1) < (s.get(a + 1) ?? -1) ? s.get(a + 1) ?? 0 : (s.get(a - 1) ?? 0) + 1, c = o - a;
			for (; o < r && c < i && e[o] === t[c];) o++, c++;
			if (s.set(a, o), o >= r && c >= i) {
				l = !0;
				break;
			}
		}
	}
	if (!l) return o();
	let u = [], d = r, f = i;
	for (let r = c.length - 1; r >= 0; r--) {
		let i = c[r], a = d - f, o = a === -r || a !== r && (i.get(a - 1) ?? -1) < (i.get(a + 1) ?? -1), s = o ? a + 1 : a - 1, l = i.get(s) ?? 0, p = l - s;
		for (; d > l && f > p;) d--, f--, u.push({
			kind: "same",
			text: e[d],
			before: n + d + 1,
			after: n + f + 1
		});
		r > 0 && (o ? (f--, u.push({
			kind: "added",
			text: t[f],
			before: null,
			after: n + f + 1
		})) : (d--, u.push({
			kind: "removed",
			text: e[d],
			before: n + d + 1,
			after: null
		})));
	}
	return u.reverse();
}
function tt(e) {
	return {
		added: e.filter((e) => e.kind === "added").length,
		removed: e.filter((e) => e.kind === "removed").length
	};
}
function nt(e, t) {
	if (t === "json") try {
		return JSON.parse(e), { valid: !0 };
	} catch (e) {
		return {
			valid: !1,
			message: e instanceof Error ? e.message : String(e)
		};
	}
	if (t === "xml") {
		if (e.trim() === "") return {
			valid: !1,
			message: "The body is empty."
		};
		let t = new DOMParser().parseFromString(e, "application/xml").getElementsByTagName("parsererror")[0];
		return t === void 0 ? { valid: !0 } : {
			valid: !1,
			message: (t.textContent ?? "").trim() || "The XML is not well formed."
		};
	}
	return { valid: !0 };
}
// src/components/editor/ImpexLineEditor.vue?vue&type=script&setup=true&lang.ts
var rt = {
	class: "space-y-2",
	"data-testid": "impex-line-editor"
}, it = { class: "flex flex-wrap items-center gap-2" }, at = {
	class: "text-sm text-muted",
	"data-testid": "impex-line-editor-position"
}, ot = ["aria-label"], st = ["data-line", "onClick"], ct = /* @__PURE__ */ O({
	__name: "ImpexLineEditor",
	props: {
		modelValue: { required: !0 },
		modelModifiers: {}
	},
	emits: ["update:modelValue"],
	setup(e) {
		let t = ie(e, "modelValue"), { t: n } = V(), r = ae("editor"), i = P(0), a = b(() => Q(t.value));
		function o(e) {
			let t = e.target;
			t instanceof HTMLTextAreaElement && (i.value = qe(t.value, t.selectionStart ?? 0));
		}
		async function s(e, n) {
			t.value = Ke(e), i.value = Math.max(0, Math.min(n, e.length - 1)), await j();
			let a = r.value?.querySelector("textarea");
			if (a) {
				let t = Je(e, i.value);
				a.focus(), a.setSelectionRange(t, t);
			}
		}
		function c() {
			return s(Ye(a.value, i.value), i.value + 1);
		}
		function l() {
			return s(Xe(a.value, i.value), i.value);
		}
		function u(e) {
			return s(Ze(a.value, i.value, e), i.value + e);
		}
		function d(e) {
			return s(a.value, e);
		}
		return (e, s) => {
			let f = p, m = v;
			return M(), C("div", rt, [w("div", it, [
				w("span", at, L(R(n)("impex.replay.line_of", {
					line: R(i) + 1,
					count: R(a).length
				})), 1),
				D(f, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-plus",
					"data-testid": "impex-line-editor-insert",
					onClick: c
				}, {
					default: B(() => [E(L(R(n)("impex.replay.insert_line")), 1)]),
					_: 1
				}),
				D(f, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-trash-2",
					"data-testid": "impex-line-editor-delete",
					onClick: l
				}, {
					default: B(() => [E(L(R(n)("impex.replay.delete_line")), 1)]),
					_: 1
				}),
				D(f, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-arrow-up",
					disabled: R(i) === 0,
					"data-testid": "impex-line-editor-up",
					onClick: s[0] ||= (e) => u(-1)
				}, {
					default: B(() => [E(L(R(n)("impex.replay.move_up")), 1)]),
					_: 1
				}, 8, ["disabled"]),
				D(f, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-arrow-down",
					disabled: R(i) >= R(a).length - 1,
					"data-testid": "impex-line-editor-down",
					onClick: s[1] ||= (e) => u(1)
				}, {
					default: B(() => [E(L(R(n)("impex.replay.move_down")), 1)]),
					_: 1
				}, 8, ["disabled"])
			]), w("div", {
				ref_key: "editor",
				ref: r,
				class: "flex max-h-[32rem] overflow-auto rounded-md border border-default font-mono text-xs leading-5",
				onClickCapture: o,
				onKeyupCapture: o,
				onSelectCapture: o
			}, [w("ol", {
				class: "shrink-0 select-none border-r border-default bg-elevated/50 px-2 py-2 text-right text-muted",
				"data-testid": "impex-line-editor-gutter",
				"aria-label": R(n)("impex.replay.line_numbers")
			}, [(M(!0), C(y, null, F(R(a), (e, t) => (M(), C("li", {
				key: t,
				class: re(t === R(i) ? "font-semibold text-highlighted" : ""),
				"data-line": t + 1,
				onClick: (e) => d(t)
			}, L(t + 1), 11, st))), 128))], 8, ot), D(m, {
				modelValue: t.value,
				"onUpdate:modelValue": s[2] ||= (e) => t.value = e,
				rows: Math.max(R(a).length, 4),
				autoresize: "",
				variant: "none",
				class: "w-full",
				ui: { base: "font-mono text-xs leading-5 whitespace-pre resize-none py-2" },
				spellcheck: "false",
				wrap: "off",
				"aria-label": R(n)("impex.replay.editor"),
				"data-testid": "impex-line-editor-text"
			}, null, 8, [
				"modelValue",
				"rows",
				"aria-label"
			])], 544)]);
		};
	}
}), lt = ["data-mode"], ut = {
	key: 0,
	class: "flex flex-wrap items-center justify-between gap-2"
}, dt = { class: "text-sm text-muted" }, ft = {
	key: 4,
	class: "max-h-[40rem] overflow-auto",
	"data-testid": "impex-json-form"
}, pt = /* @__PURE__ */ O({
	__name: "ImpexBodyEditor",
	props: /*@__PURE__*/ A({ format: {} }, {
		modelValue: { required: !0 },
		modelModifiers: {}
	}),
	emits: ["update:modelValue"],
	setup(e) {
		let t = e, n = ie(e, "modelValue"), { t: r } = V(), i = P(t.format === "lines"), a = P(null), o = P(null), s = P(null), c, l;
		function u(e) {
			if (t.format === "json") {
				let t = Y(e);
				if (t === null) {
					let t = nt(e, "json");
					return t.valid ? r("impex.editor.not_json") : t.message;
				}
				return c = k(Y(e).root), a.value = t, null;
			}
			let n = W(e);
			return n === null ? r("impex.editor.not_csv") : (l = k(W(e)), o.value = n, null);
		}
		t.format !== "lines" && (s.value = u(n.value), i.value = s.value !== null), z(a, (e) => {
			e !== null && !i.value && (n.value = _e(e, c));
		}, { deep: !0 }), z(o, (e) => {
			e !== null && !i.value && (n.value = ue(e, l));
		}, { deep: !0 });
		function f() {
			s.value = null, i.value = !0;
		}
		function p() {
			s.value = u(n.value), i.value = s.value !== null;
		}
		return (t, c) => {
			let l = g, u = d;
			return M(), C("div", {
				class: "space-y-3",
				"data-testid": "impex-body-editor",
				"data-mode": R(i) ? "raw" : e.format
			}, [
				e.format === "lines" ? S("", !0) : (M(), C("div", ut, [w("p", dt, L(R(i) ? R(r)("impex.editor.raw_hint") : R(r)(`impex.editor.${e.format}_hint`)), 1), D(l, {
					"model-value": R(i),
					label: R(r)("impex.editor.edit_raw"),
					"data-testid": "impex-editor-raw",
					"onUpdate:modelValue": c[0] ||= (e) => e ? f() : p()
				}, null, 8, ["model-value", "label"])])),
				R(i) && e.format !== "lines" && R(s) === null ? (M(), x(u, {
					key: 1,
					color: "warning",
					variant: "subtle",
					icon: "i-lucide-triangle-alert",
					description: R(r)("impex.editor.raw_warning"),
					"data-testid": "impex-editor-raw-warning"
				}, null, 8, ["description"])) : S("", !0),
				R(s) === null ? S("", !0) : (M(), x(u, {
					key: 2,
					color: "error",
					variant: "subtle",
					icon: "i-lucide-circle-alert",
					title: R(r)(`impex.editor.${e.format === "csv" ? "csv" : "json"}_unparsed`),
					description: R(s),
					"data-testid": "impex-editor-parse-error"
				}, null, 8, ["title", "description"])),
				R(i) ? (M(), x(ct, {
					key: 3,
					modelValue: n.value,
					"onUpdate:modelValue": c[1] ||= (e) => n.value = e
				}, null, 8, ["modelValue"])) : e.format === "json" && R(a) ? (M(), C("div", ft, [D(Ge, {
					node: R(a).root,
					path: ""
				}, null, 8, ["node"])])) : e.format === "csv" && R(o) ? (M(), x(De, {
					key: 5,
					document: R(o)
				}, null, 8, ["document"])) : S("", !0)
			], 8, lt);
		};
	}
});
function mt(e, t, n) {
	let r = (n ?? "").toLowerCase();
	if (t === "json" || r.includes("json")) {
		let t = Y(e);
		return t !== null && Ce(t.root) <= 5e3 ? "json" : "lines";
	}
	if (r.includes("csv") || t === "text" && !r.includes("xml")) {
		let t = W(e);
		return t !== null && (t.rows.length + 1) * t.header.length <= 2e4 ? "csv" : "lines";
	}
	return "lines";
}
// src/components/editor/changeSummary.ts
function $(e) {
	return e.reduce((t, n, r) => {
		if ("row" in n) return `${t}${t === "" ? "" : " "}row ${n.row}`;
		let i = e[r - 1];
		return t === "" ? n.key : `${t}${i !== void 0 && "row" in i ? " " : "."}${n.key}`;
	}, "");
}
function ht(e, t) {
	let n = e.length, r = t.length;
	if (n * r > 1e6) {
		let i = [];
		for (let a = 0; a < Math.max(n, r); a++) i.push(a < n && a < r && e[a] === t[a] ? { same: !0 } : {
			same: !1,
			removed: a < n ? [a] : [],
			added: a < r ? [a] : []
		});
		return i;
	}
	let i = Array.from({ length: n + 1 }, () => Array(r + 1).fill(0));
	for (let a = n - 1; a >= 0; a--) for (let n = r - 1; n >= 0; n--) i[a][n] = e[a] === t[n] ? i[a + 1][n + 1] + 1 : Math.max(i[a + 1][n], i[a][n + 1]);
	let a = [], o = {
		removed: [],
		added: []
	}, s = 0, c = 0, l = () => {
		(o.removed.length > 0 || o.added.length > 0) && (a.push({
			same: !1,
			...o
		}), o = {
			removed: [],
			added: []
		});
	};
	for (; s < n || c < r;) s < n && c < r && e[s] === t[c] ? (l(), a.push({ same: !0 }), s++, c++) : c >= r || s < n && i[s + 1][c] >= i[s][c + 1] ? o.removed.push(s++) : o.added.push(c++);
	return l(), a;
}
function gt(e, t, n, r, i, a) {
	let o = e.map(n), s = t.map(n);
	if (o.join("\0") === s.join("\0")) return [];
	if (o.length === s.length && [...o].sort().join("\0") === [...s].sort().join("\0")) return [{
		kind: "reordered",
		path: $(r)
	}];
	let c = [];
	for (let n of ht(o, s)) {
		if (n.same) continue;
		let o = 0;
		for (; o < Math.min(n.removed.length, n.added.length) && a(e[n.removed[o]], t[n.added[o]]);) o++;
		for (let a = 0; a < o; a++) c.push(...i(e[n.removed[a]], t[n.added[a]], [...r, { row: n.added[a] + 1 }]));
		for (let e of n.removed.slice(o)) c.push({
			kind: "row-removed",
			path: $(r),
			row: e + 1
		});
		for (let e of n.added.slice(o)) c.push({
			kind: "row-added",
			path: $(r),
			row: e + 1
		});
	}
	return c;
}
function _t(e) {
	switch (e.kind) {
		case "number": return e.raw;
		case "boolean": return e.value ? "true" : "false";
		case "null": return "null";
		default: return null;
	}
}
function vt(e, t, n = []) {
	if (X(e) === X(t)) return [];
	if (e.kind === "object" && t.kind === "object") {
		let r = [];
		for (let i of e.entries) {
			let e = t.entries.find((e) => e.key === i.key);
			r.push(...e === void 0 ? [{
				kind: "removed",
				path: $([...n, { key: i.key }])
			}] : vt(i.value, e.value, [...n, { key: i.key }]));
		}
		for (let i of t.entries) e.entries.some((e) => e.key === i.key) || r.push({
			kind: "added",
			path: $([...n, { key: i.key }])
		});
		return r;
	}
	if (e.kind === "array" && t.kind === "array") return gt(e.items, t.items, X, n, (e, t, n) => vt(e, t, n), yt);
	let r = _t(e), i = _t(t);
	return Z(e) && Z(t) && r !== null && i !== null ? [{
		kind: "value",
		path: $(n),
		before: r,
		after: i
	}] : [{
		kind: "changed",
		path: $(n)
	}];
}
function yt(e, t) {
	return e.kind !== "object" || t.kind !== "object" ? e.kind === t.kind || Z(e) && Z(t) : e.entries.some((e) => t.entries.some((t) => t.key === e.key && X(t.value) === X(e.value)));
}
var bt = /^-?\d+(?:[.,]\d+)?$/;
function xt(e, t, n) {
	return gt(t, n, (e) => JSON.stringify(e.map((e) => e.value)), [], (t, n, r) => n.flatMap((n, i) => {
		let a = t[i]?.value ?? "";
		if (a === n.value) return [];
		let o = $([...r, { key: e[i]?.value || `column ${i + 1}` }]);
		return bt.test(a) && bt.test(n.value) ? [{
			kind: "value",
			path: o,
			before: a,
			after: n.value
		}] : [{
			kind: "changed",
			path: o
		}];
	}), (e, t) => e.some((e, n) => t[n]?.value === e.value));
}
function St(e, t, n) {
	if (e === "json") {
		let e = Y(t), r = Y(n);
		return e && r ? vt(e.root, r.root) : null;
	}
	if (e === "csv") {
		let e = W(t), r = W(n);
		return !e || !r ? null : [...JSON.stringify(e.header.map((e) => e.value)) === JSON.stringify(r.header.map((e) => e.value)) ? [] : [{
			kind: "changed",
			path: "header"
		}], ...xt(r.header, e.rows, r.rows)];
	}
	return null;
}
function Ct(e, t) {
	let n = e.path === "" ? t("impex.changes.body", {}) : e.path;
	switch (e.kind) {
		case "value": return t("impex.changes.value", {
			path: n,
			before: e.before,
			after: e.after
		});
		case "row-added":
		case "row-removed": return t(`impex.changes.${e.kind === "row-added" ? "row_added" : "row_removed"}${e.path === "" ? "_top" : ""}`, {
			path: n,
			row: e.row
		});
		case "reordered": return t(`impex.changes.reordered${e.path === "" ? "_top" : ""}`, { path: n });
		default: return t(`impex.changes.${e.kind}`, { path: n });
	}
}
// src/pages/messages/[message].vue?vue&type=script&setup=true&lang.ts
var wt = {
	class: "space-y-4",
	"data-testid": "impex-message"
}, Tt = {
	key: 0,
	class: "space-y-4"
}, Et = { class: "font-mono" }, Dt = { class: "flex flex-wrap items-center justify-between gap-2" }, Ot = { class: "font-medium" }, kt = { class: "space-y-3" }, At = {
	key: 2,
	class: "space-y-3",
	"data-testid": "impex-replay-review-step"
}, jt = {
	key: 0,
	class: "text-sm text-muted",
	"data-testid": "impex-replay-unchanged"
}, Mt = { class: "text-sm font-medium" }, Nt = {
	key: 0,
	class: "list-disc space-y-1 pl-5 text-sm",
	"data-testid": "impex-replay-changes"
}, Pt = {
	key: 1,
	class: "text-sm text-muted",
	"data-testid": "impex-replay-changes-unknown"
}, Ft = {
	key: 3,
	id: "impex-replay-diff",
	class: "space-y-2",
	"data-testid": "impex-replay-diff"
}, It = {
	class: "text-sm text-muted",
	"data-testid": "impex-replay-diff-summary"
}, Lt = { class: "max-h-[32rem] overflow-auto rounded-md border border-default font-mono text-xs leading-5" }, Rt = ["data-kind"], zt = { class: "w-10 shrink-0 select-none px-1 text-right text-muted" }, Bt = { class: "w-10 shrink-0 select-none px-1 text-right text-muted" }, Vt = { class: "w-4 shrink-0 select-none" }, Ht = { class: "flex flex-wrap justify-end gap-2" }, Ut = { class: "font-medium" }, Wt = { class: "space-y-1 text-sm" }, Gt = { class: "text-muted" }, Kt = { class: "font-medium" }, qt = { class: "overflow-x-auto text-xs" }, Jt = { class: "font-medium" }, Yt = {
	class: "overflow-x-auto whitespace-pre-wrap text-xs",
	"data-testid": "impex-message-body"
}, Xt = {
	key: 0,
	class: "mt-2 text-sm text-muted"
}, Zt = { class: "font-medium" }, Qt = { class: "overflow-x-auto text-xs" }, $t = /* @__PURE__ */ O({
	__name: "[message]",
	setup(ee) {
		let { t: h } = V(), g = ce(), _ = b(() => String(g.params.message ?? "")), v = a(async (e) => u(await e.GET("/messages/{message}", { params: { path: { message: _.value } } })).data, _), T = a(async (e) => u(await e.GET("/messages/{message}/body", { params: { path: { message: _.value } } })).data, _), O = a(async (e) => u(await e.GET("/messages", { params: { query: { replayed_from: _.value } } })).data, _), k = n(), A = P("closed"), j = P(""), N = P(!1), I = b(() => {
			let e = v.data.value?.signature_valid;
			return h(e === !0 ? "impex.message.verified" : e === !1 ? "impex.message.bad_signature" : "impex.message.unsigned");
		}), ie = b(() => {
			let e = v.data.value;
			return e ? [
				{
					key: "when",
					label: h("impex.messages.when"),
					value: i(e.occurred_at)
				},
				{
					key: "transport",
					label: h("impex.messages.transport"),
					value: e.transport
				},
				{
					key: "status_code",
					label: h("impex.messages.status_code"),
					value: e.status_code
				},
				{
					key: "duration",
					label: h("impex.message.duration"),
					value: e.duration_ms === null ? null : h("impex.message.milliseconds", { count: e.duration_ms })
				},
				{
					key: "size",
					label: h("impex.message.size"),
					value: h("impex.message.bytes", { count: e.bytes })
				},
				{
					key: "signature",
					label: h("impex.message.signature"),
					value: I.value,
					testid: "impex-message-signature"
				},
				...e.run_id ? [{
					key: "run",
					label: h("impex.message.run"),
					wide: !0
				}] : [],
				...e.replayed_from_id ? [{
					key: "replay_of",
					label: h("impex.replay.replay_of"),
					value: e.replayed_from_id,
					href: r(e.replayed_from_id),
					mono: !0,
					testid: "impex-message-replay-of"
				}, {
					key: "body_edited",
					label: h("impex.replay.body_edited"),
					value: e.body_edited ? h("impex.replay.yes") : h("impex.replay.no")
				}] : []
			] : [];
		}), ae = b(() => {
			let e = T.data.value;
			return !e || e.editable ? null : e.reason === "too_large" ? h("impex.replay.too_large", {
				bytes: e.bytes,
				max: e.editable_max_bytes
			}) : h(`impex.replay.reasons.${e.reason ?? "not_kept"}`);
		}), z = b(() => T.data.value?.body ?? ""), H = b(() => T.data.value?.syntax ?? "text"), U = b(() => nt(j.value, H.value)), le = b(() => $e(Q(z.value), Q(j.value))), W = b(() => tt(le.value)), G = b(() => j.value !== z.value), K = b(() => mt(z.value, H.value, T.data.value?.content_type ?? null)), ue = b(() => St(K.value, z.value, j.value)), q = b(() => new TextEncoder().encode(j.value).length > (T.data.value?.editable_max_bytes ?? Infinity));
		function J(e) {
			N.value = !1, A.value = e;
		}
		function de() {
			N.value = !N.value;
		}
		function fe() {
			k.reset(), j.value = z.value, A.value = "editing";
		}
		async function Y(e) {
			let t = v.client;
			t && await k.run(async () => u(await t.POST("/messages/{message}/replay", {
				params: { path: { message: _.value } },
				body: e === void 0 ? {} : { body: e }
			})).data, async (e) => (A.value = "closed", await O.reload(), h("impex.replay.done", { id: e.id })));
		}
		return (n, a) => {
			let u = p, ee = l, g = d, b = f, P = m, I = te, z = s, V = c;
			return M(), C("div", wt, [D(V, {
				"screen-key": "impex.message",
				record: R(_)
			}, {
				default: B(() => [D(t, {
					error: R(v).error.value,
					ready: R(v).data.value !== null
				}, {
					default: B(() => [R(v).data.value ? (M(), C("div", Tt, [
						D(ee, { title: `${R(h)(`impex.directions.${R(v).data.value.direction}`)} · ${R(v).data.value.channel}` }, {
							meta: B(() => [w("p", Et, L(R(v).data.value.method) + " " + L(R(v).data.value.endpoint), 1)]),
							default: B(() => [R(T).data.value?.available ? (M(), C(y, { key: 0 }, [D(u, {
								variant: "outline",
								icon: "i-lucide-rotate-cw",
								loading: R(k).busy.value,
								"data-testid": "impex-message-retry",
								onClick: a[0] ||= (e) => Y()
							}, {
								default: B(() => [E(L(R(h)("impex.replay.retry")), 1)]),
								_: 1
							}, 8, ["loading"]), R(T).data.value.editable ? (M(), x(u, {
								key: 0,
								variant: "outline",
								icon: "i-lucide-pencil",
								disabled: R(A) !== "closed",
								"data-testid": "impex-message-edit",
								onClick: fe
							}, {
								default: B(() => [E(L(R(h)("impex.replay.edit")), 1)]),
								_: 1
							}, 8, ["disabled"])) : S("", !0)], 64)) : S("", !0)]),
							_: 1
						}, 8, ["title"]),
						D(e, { action: R(k) }, null, 8, ["action"]),
						R(ae) ? (M(), x(g, {
							key: 0,
							color: "neutral",
							variant: "subtle",
							icon: "i-lucide-info",
							description: R(ae),
							"data-testid": "impex-message-not-editable"
						}, null, 8, ["description"])) : S("", !0),
						R(A) === "closed" ? S("", !0) : (M(), x(P, {
							key: 1,
							"data-testid": "impex-replay-editor"
						}, {
							header: B(() => [w("div", Dt, [w("h2", Ot, L(R(h)("impex.replay.edit_title")), 1), D(b, {
								color: R(U).valid ? "success" : "error",
								variant: "subtle",
								"data-testid": "impex-replay-syntax"
							}, {
								default: B(() => [E(L(R(U).valid ? R(h)("impex.replay.syntax_valid", { syntax: R(H).toUpperCase() }) : R(h)("impex.replay.syntax_invalid", { syntax: R(H).toUpperCase() })), 1)]),
								_: 1
							}, 8, ["color"])])]),
							footer: B(() => [w("div", Ht, [D(u, {
								variant: "ghost",
								"data-testid": "impex-replay-cancel",
								onClick: a[2] ||= (e) => J("closed")
							}, {
								default: B(() => [E(L(R(h)("impex.common.cancel")), 1)]),
								_: 1
							}), R(A) === "editing" ? (M(), x(u, {
								key: 0,
								disabled: !R(U).valid || R(q),
								"data-testid": "impex-replay-review",
								onClick: a[3] ||= (e) => J("reviewing")
							}, {
								default: B(() => [E(L(R(h)("impex.replay.review")), 1)]),
								_: 1
							}, 8, ["disabled"])) : (M(), C(y, { key: 1 }, [D(u, {
								variant: "outline",
								"data-testid": "impex-replay-back",
								onClick: a[4] ||= (e) => J("editing")
							}, {
								default: B(() => [E(L(R(h)("impex.replay.back")), 1)]),
								_: 1
							}), D(u, {
								icon: "i-lucide-send",
								disabled: !R(U).valid || R(q),
								loading: R(k).busy.value,
								"data-testid": "impex-replay-send",
								onClick: a[5] ||= (e) => Y(R(j))
							}, {
								default: B(() => [E(L(R(h)("impex.replay.send")), 1)]),
								_: 1
							}, 8, ["disabled", "loading"])], 64))])]),
							default: B(() => [w("div", kt, [
								se(D(pt, {
									modelValue: R(j),
									"onUpdate:modelValue": a[1] ||= (e) => ne(j) ? j.value = e : null,
									format: R(K)
								}, null, 8, ["modelValue", "format"]), [[oe, R(A) === "editing"]]),
								R(U).valid ? S("", !0) : (M(), x(g, {
									key: 0,
									color: "error",
									variant: "subtle",
									icon: "i-lucide-circle-alert",
									title: R(h)("impex.replay.syntax_invalid", { syntax: R(H).toUpperCase() }),
									description: R(U).message,
									"data-testid": "impex-replay-syntax-error"
								}, null, 8, ["title", "description"])),
								R(q) ? (M(), x(g, {
									key: 1,
									color: "error",
									variant: "subtle",
									icon: "i-lucide-circle-alert",
									description: R(h)("impex.replay.too_large_edit", { max: R(T).data.value?.editable_max_bytes ?? 0 }),
									"data-testid": "impex-replay-over-limit"
								}, null, 8, ["description"])) : S("", !0),
								R(A) === "reviewing" ? (M(), C("div", At, [
									R(G) ? R(K) === "lines" ? S("", !0) : (M(), C(y, { key: 1 }, [w("h3", Mt, L(R(h)("impex.replay.changes_title")), 1), R(ue) ? (M(), C("ul", Nt, [(M(!0), C(y, null, F(R(ue), (e, t) => (M(), C("li", { key: t }, L(R(Ct)(e, R(h))), 1))), 128))])) : (M(), C("p", Pt, L(R(h)("impex.replay.changes_unknown", { format: R(K).toUpperCase() })), 1))], 64)) : (M(), C("p", jt, L(R(h)("impex.replay.unchanged")), 1)),
									R(G) && R(K) !== "lines" ? (M(), x(u, {
										key: 2,
										size: "xs",
										variant: "link",
										icon: R(N) ? "i-lucide-chevron-down" : "i-lucide-chevron-right",
										"aria-expanded": R(N),
										"aria-controls": "impex-replay-diff",
										"data-testid": "impex-replay-show-diff",
										onClick: de
									}, {
										default: B(() => [E(L(R(N) ? R(h)("impex.replay.hide_raw_diff") : R(h)("impex.replay.show_raw_diff")), 1)]),
										_: 1
									}, 8, ["icon", "aria-expanded"])) : S("", !0),
									R(G) && (R(N) || R(K) === "lines") ? (M(), C("div", Ft, [w("p", It, L(R(h)("impex.replay.diff_summary", {
										added: R(W).added,
										removed: R(W).removed
									})), 1), w("div", Lt, [(M(!0), C(y, null, F(R(le), (e, t) => (M(), C("div", {
										key: t,
										class: re(["flex whitespace-pre", e.kind === "added" ? "bg-success/10 text-success" : e.kind === "removed" ? "bg-error/10 text-error" : ""]),
										"data-kind": e.kind
									}, [
										w("span", zt, L(e.before ?? ""), 1),
										w("span", Bt, L(e.after ?? ""), 1),
										w("span", Vt, L(e.kind === "added" ? "+" : e.kind === "removed" ? "-" : " "), 1),
										w("span", null, L(e.text), 1)
									], 10, Rt))), 128))])])) : S("", !0)
								])) : S("", !0)
							])]),
							_: 1
						})),
						D(P, null, {
							default: B(() => [D(z, {
								items: R(ie),
								columns: 2,
								empty: R(h)("impex.common.none"),
								"data-testid": "impex-message-details"
							}, {
								run: B(() => [D(I, {
									to: R(o)(R(v).data.value.run_id ?? ""),
									class: "atrium-mono",
									"data-testid": "impex-message-run"
								}, {
									default: B(() => [E(L(R(v).data.value.run_id), 1)]),
									_: 1
								}, 8, ["to"])]),
								_: 1
							}, 8, ["items", "empty"])]),
							_: 1
						}),
						R(O).data.value?.length ? (M(), x(P, {
							key: 2,
							"data-testid": "impex-message-replays"
						}, {
							header: B(() => [w("h2", Ut, L(R(h)("impex.replay.replays")), 1)]),
							default: B(() => [w("ul", Wt, [(M(!0), C(y, null, F(R(O).data.value, (e) => (M(), C("li", {
								key: e.id,
								class: "flex flex-wrap items-center gap-2"
							}, [
								D(I, {
									to: R(r)(e.id),
									class: "atrium-mono",
									"data-testid": `impex-message-replay-${e.id}`
								}, {
									default: B(() => [E(L(e.id), 1)]),
									_: 2
								}, 1032, ["to", "data-testid"]),
								w("span", Gt, L(R(i)(e.occurred_at)), 1),
								e.body_edited ? (M(), x(b, {
									key: 0,
									color: "warning",
									variant: "subtle"
								}, {
									default: B(() => [E(L(R(h)("impex.replay.edited")), 1)]),
									_: 1
								})) : S("", !0),
								e.status_code === null ? S("", !0) : (M(), x(b, {
									key: 1,
									color: e.status_code >= 400 ? "error" : "success",
									variant: "subtle"
								}, {
									default: B(() => [E(L(e.status_code), 1)]),
									_: 2
								}, 1032, ["color"]))
							]))), 128))])]),
							_: 1
						})) : S("", !0),
						R(v).data.value.headers && Object.keys(R(v).data.value.headers).length ? (M(), x(P, { key: 3 }, {
							header: B(() => [w("h2", Kt, L(R(h)("impex.message.headers")), 1)]),
							default: B(() => [w("pre", qt, L(JSON.stringify(R(v).data.value.headers, null, 2)), 1)]),
							_: 1
						})) : S("", !0),
						D(P, null, {
							header: B(() => [w("h2", Jt, L(R(h)("impex.message.body")), 1)]),
							default: B(() => [w("pre", Yt, L(R(v).data.value.body_preview || R(h)("impex.message.empty_body")), 1), R(v).data.value.body_artifact_id ? (M(), C("p", Xt, L(R(h)("impex.message.body_on_disk", { id: R(v).data.value.body_artifact_id })), 1)) : S("", !0)]),
							_: 1
						}),
						R(v).data.value.error ? (M(), x(P, { key: 4 }, {
							header: B(() => [w("h2", Zt, L(R(h)("impex.run.error")), 1)]),
							default: B(() => [w("pre", Qt, L(JSON.stringify(R(v).data.value.error, null, 2)), 1)]),
							_: 1
						})) : S("", !0)
					])) : S("", !0)]),
					_: 1
				}, 8, ["error", "ready"])]),
				_: 1
			}, 8, ["record"])]);
		};
	}
});
export { $t as default };
