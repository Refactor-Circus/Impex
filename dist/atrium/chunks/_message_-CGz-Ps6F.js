import { t as e } from "./ImpexFlash-0zPnKlOX.js";
import { t } from "./ImpexState-C2BI291k.js";
import { C as n, h as r, p as i, v as a, x as o } from "./shared-DZX6gqky.js";
import { AtriumDetails as s, AtriumIntegrationScreen as c, AtriumPageHeader as l, integrationData as u } from "@refactor-circus/atrium";
import { UAlert as d, UBadge as f, UButton as p, UCard as m, UFormField as h, UInput as g, ULink as ee, USwitch as _, UTable as v, UTextarea as y } from "@refactor-circus/atrium/ui";
import { Fragment as b, computed as x, createBlock as S, createCommentVNode as C, createElementBlock as w, createElementVNode as T, createSlots as E, createTextVNode as D, createVNode as O, defineComponent as k, isRef as te, markRaw as A, mergeModels as j, normalizeClass as M, openBlock as N, reactive as P, ref as F, renderList as I, resolveComponent as ne, toDisplayString as L, toRaw as R, unref as z, useModel as B, vShow as re, watch as ie, withCtx as V, withDirectives as ae } from "vue";
import { useI18n as H } from "vue-i18n";
import { useRoute as oe } from "vue-router";
// src/components/editor/jsonDocument.ts
var U = /^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?$/, W = class {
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
function se(e) {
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
function G(e) {
	try {
		return {
			source: e,
			style: se(e),
			root: new W(e).document()
		};
	} catch {
		return null;
	}
}
function K(e, t) {
	return t && e.raw !== void 0 && JSON.parse(e.raw) === e.value ? e.raw : JSON.stringify(e.value);
}
function ce(e, t) {
	return t && e.rawKey !== void 0 && JSON.parse(e.rawKey) === e.key ? e.rawKey : JSON.stringify(e.key);
}
function q(e, t, n, r) {
	switch (e.kind) {
		case "string": return K(e, r);
		case "number": return e.raw;
		case "boolean": return e.value ? "true" : "false";
		case "null": return "null";
	}
	let i = e.kind === "object" ? e.entries.map((e) => `${ce(e, r)}${t.colon}${q(e.value, t, n + 1, r)}`) : e.items.map((e) => q(e, t, n + 1, r)), [a, o] = e.kind === "object" ? ["{", "}"] : ["[", "]"];
	if (i.length === 0) return a + o;
	if (t.indent === null) return a + i.join(t.comma) + o;
	let s = t.eol + t.indent.repeat(n + 1);
	return a + s + i.join(`,${s}`) + t.eol + t.indent.repeat(n) + o;
}
var le = {
	indent: null,
	colon: ":",
	comma: ",",
	eol: "\n",
	leading: "",
	trailing: ""
};
function J(e) {
	return q(e, le, 0, !1);
}
function ue(e, t) {
	let n = t ?? G(e.source)?.root;
	return n !== void 0 && J(n) === J(e.root) ? e.source : e.style.leading + q(e.root, e.style, 0, !0) + e.style.trailing;
}
function Y(e) {
	return e.kind !== "object" && e.kind !== "array";
}
function de(e) {
	return e.kind === "array" && e.items.length > 0 && e.items.every((e) => e.kind === "object");
}
function fe(e) {
	let t = [];
	for (let n of e) if (n.kind === "object") for (let e of n.entries) t.includes(e.key) || t.push(e.key);
	return t;
}
function X(e, t) {
	return e.kind === "object" ? e.entries.find((e) => e.key === t) : void 0;
}
function Z(e) {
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
				value: Z(e.value)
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
function pe(e) {
	return {
		kind: "object",
		entries: fe(e).map((t) => ({
			key: t,
			value: Z(e.map((e) => X(e, t)?.value).find((e) => e !== void 0))
		}))
	};
}
function Q(e) {
	return 1 + (e.kind === "object" ? e.entries.reduce((e, t) => e + Q(t.value), 0) : e.kind === "array" ? e.items.reduce((e, t) => e + Q(t), 0) : 0);
}
function me(e, t, n) {
	let r = t + n;
	if (t < 0 || t >= e.length || r < 0 || r >= e.length) return;
	let [i] = e.splice(t, 1);
	e.splice(r, 0, i);
}
// src/components/editor/ImpexJsonScalar.vue?vue&type=script&setup=true&lang.ts
var he = { class: "min-w-0" }, ge = {
	key: 0,
	class: "mt-1 text-xs text-error"
}, _e = /* @__PURE__ */ k({
	__name: "ImpexJsonScalar",
	props: {
		node: {},
		label: {},
		testid: {}
	},
	setup(e) {
		let t = e, { t: n } = H(), r = x(() => t.node.kind === "number" && !U.test(t.node.raw));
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
			let c = y, l = g, u = _, d = f;
			return N(), w("div", he, [e.node.kind === "string" && /[\r\n]/.test(e.node.value) ? (N(), S(c, {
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
			])) : e.node.kind === "string" ? (N(), S(l, {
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
			])) : e.node.kind === "number" ? (N(), w(b, { key: 2 }, [O(l, {
				"model-value": e.node.raw,
				inputmode: "decimal",
				class: "w-full",
				color: z(r) ? "error" : void 0,
				"aria-label": e.label,
				"aria-invalid": z(r),
				"data-testid": e.testid,
				"onUpdate:modelValue": a
			}, null, 8, [
				"model-value",
				"color",
				"aria-label",
				"aria-invalid",
				"data-testid"
			]), z(r) ? (N(), w("p", ge, L(z(n)("impex.editor.not_a_number")), 1)) : C("", !0)], 64)) : e.node.kind === "boolean" ? (N(), S(u, {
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
			])) : (N(), S(d, {
				key: 4,
				color: "neutral",
				variant: "subtle",
				class: "font-mono",
				"data-testid": e.testid
			}, {
				default: V(() => [...s[0] ||= [D("null", -1)]]),
				_: 1
			}, 8, ["data-testid"]))]);
		};
	}
}), ve = ["data-testid"], ye = { class: "flex gap-1" }, be = ["aria-label", "data-testid"], xe = { class: "flex items-center justify-between gap-2" }, Se = { class: "text-sm font-medium" }, Ce = /* @__PURE__ */ k({
	__name: "ImpexJsonTable",
	props: {
		node: {},
		path: {}
	},
	setup(e) {
		let t = e, { t: n } = H(), r = x(() => fe(t.node.items)), i = x(() => [...r.value.map((e, t) => ({
			id: `c${t}`,
			header: e
		})), {
			id: "actions",
			header: n("impex.editor.row_actions")
		}]), a = x(() => [...t.node.items]), o = F(null), s = x(() => `impex-json-${(t.path || "root").replace(/\s+/g, "-")}`);
		function c(e, n) {
			let r = t.node.items[e];
			return r === void 0 ? void 0 : X(r, n)?.value;
		}
		function l(e, t) {
			let n = c(e, t);
			return n !== void 0 && Y(n) ? n : void 0;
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
			let r = t.node.items[e], i = t.node.items.map((e) => X(e, n)?.value).find((e) => e !== void 0);
			r?.kind === "object" && r.entries.push({
				key: n,
				value: Z(i)
			});
		}
		function m(e, t) {
			o.value = {
				row: e,
				key: t
			};
		}
		function h() {
			o.value = null;
		}
		function g() {
			t.node.items.push(pe(t.node.items));
		}
		function ee(e) {
			o.value = null, t.node.items.splice(e, 1);
		}
		function _(e, n) {
			o.value = null, me(t.node.items, e, n);
		}
		let y = x(() => o.value === null ? void 0 : c(o.value.row, o.value.key));
		return (t, b) => {
			let x = p, k = v;
			return N(), w("div", {
				class: "space-y-2",
				"data-testid": `${z(s)}-table`
			}, [
				O(k, {
					data: z(a),
					columns: z(i),
					class: "rounded-md border border-default"
				}, E({
					"actions-cell": V(({ row: t }) => [T("div", ye, [
						O(x, {
							size: "xs",
							variant: "ghost",
							color: "neutral",
							icon: "i-lucide-arrow-up",
							disabled: t.index === 0,
							"aria-label": z(n)("impex.editor.move_row_up", { row: t.index + 1 }),
							"data-testid": `${z(s)}-${t.index + 1}-up`,
							onClick: (e) => _(t.index, -1)
						}, null, 8, [
							"disabled",
							"aria-label",
							"data-testid",
							"onClick"
						]),
						O(x, {
							size: "xs",
							variant: "ghost",
							color: "neutral",
							icon: "i-lucide-arrow-down",
							disabled: t.index === e.node.items.length - 1,
							"aria-label": z(n)("impex.editor.move_row_down", { row: t.index + 1 }),
							"data-testid": `${z(s)}-${t.index + 1}-down`,
							onClick: (e) => _(t.index, 1)
						}, null, 8, [
							"disabled",
							"aria-label",
							"data-testid",
							"onClick"
						]),
						O(x, {
							size: "xs",
							variant: "ghost",
							color: "error",
							icon: "i-lucide-trash-2",
							"aria-label": z(n)("impex.editor.delete_row", { row: t.index + 1 }),
							"data-testid": `${z(s)}-${t.index + 1}-delete`,
							onClick: (e) => ee(t.index)
						}, null, 8, [
							"aria-label",
							"data-testid",
							"onClick"
						])
					])]),
					_: 2
				}, [I(z(r), (e, t) => ({
					name: `c${t}-cell`,
					fn: V(({ row: t }) => [l(t.index, e) ? (N(), S(_e, {
						key: 0,
						node: l(t.index, e),
						label: d(t.index, e),
						testid: `${z(s)}-${t.index + 1}-${e}`
					}, null, 8, [
						"node",
						"label",
						"testid"
					])) : c(t.index, e) ? (N(), S(x, {
						key: 1,
						size: "xs",
						variant: "outline",
						icon: "i-lucide-pencil",
						"aria-label": z(n)("impex.editor.open_cell", {
							row: t.index + 1,
							column: e
						}),
						"data-testid": `${z(s)}-${t.index + 1}-${e}-open`,
						onClick: (n) => m(t.index, e)
					}, {
						default: V(() => [D(L(u(t.index, e)), 1)]),
						_: 2
					}, 1032, [
						"aria-label",
						"data-testid",
						"onClick"
					])) : (N(), S(x, {
						key: 2,
						size: "xs",
						variant: "ghost",
						color: "neutral",
						icon: "i-lucide-plus",
						"aria-label": z(n)("impex.editor.add_cell", {
							row: t.index + 1,
							column: e
						}),
						"data-testid": `${z(s)}-${t.index + 1}-${e}-add`,
						onClick: (n) => f(t.index, e)
					}, null, 8, [
						"aria-label",
						"data-testid",
						"onClick"
					]))])
				}))]), 1032, ["data", "columns"]),
				O(x, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-plus",
					"data-testid": `${z(s)}-add`,
					onClick: g
				}, {
					default: V(() => [D(L(z(n)("impex.editor.add_row")), 1)]),
					_: 1
				}, 8, ["data-testid"]),
				z(o) && z(y) ? (N(), w("section", {
					key: 0,
					class: "space-y-3 rounded-md border border-default p-3",
					"aria-label": z(n)("impex.editor.nested_title", {
						row: z(o).row + 1,
						column: z(o).key
					}),
					"data-testid": `${z(s)}-nested`
				}, [T("div", xe, [T("h3", Se, L(z(n)("impex.editor.nested_title", {
					row: z(o).row + 1,
					column: z(o).key
				})), 1), O(x, {
					size: "xs",
					variant: "ghost",
					icon: "i-lucide-x",
					"data-testid": `${z(s)}-nested-close`,
					onClick: h
				}, {
					default: V(() => [D(L(z(n)("impex.editor.close")), 1)]),
					_: 1
				}, 8, ["data-testid"])]), O(Me, {
					node: z(y),
					path: `${e.path}${e.path === "" ? "" : " "}row ${z(o).row + 1} ${z(o).key}`
				}, null, 8, ["node", "path"])], 8, be)) : C("", !0)
			], 8, ve);
		};
	}
}), we = ["data-testid"], Te = {
	key: 0,
	class: "text-sm text-muted"
}, Ee = {
	key: 1,
	class: "rounded-md border border-default"
}, De = { class: "text-xs font-normal text-muted" }, Oe = {
	key: 0,
	class: "border-t border-default p-3"
}, ke = ["data-testid"], Ae = {
	key: 0,
	class: "text-sm text-muted"
}, je = { class: "w-8 shrink-0 pt-1.5 text-right text-xs text-muted" }, Me = /* @__PURE__ */ k({
	__name: "ImpexJsonNode",
	props: {
		node: {},
		path: {}
	},
	setup(e) {
		let t = e, { t: n } = H(), r = P(/* @__PURE__ */ new Set());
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
			t.node.kind === "array" && t.node.items.push(Z(t.node.items[0]));
		}
		function c(e) {
			t.node.kind === "array" && t.node.items.splice(e, 1);
		}
		function l(e, n) {
			t.node.kind === "array" && me(t.node.items, e, n);
		}
		function u(e) {
			return `impex-json-${e.replace(/\s+/g, "-")}`;
		}
		return (t, d) => {
			let f = h, m = p, g = ne("ImpexJsonNode", !0);
			return z(Y)(e.node) ? (N(), S(_e, {
				key: 0,
				node: e.node,
				label: e.path || z(n)("impex.editor.value"),
				testid: u(e.path || "value")
			}, null, 8, [
				"node",
				"label",
				"testid"
			])) : e.node.kind === "object" ? (N(), w("div", {
				key: 1,
				class: "space-y-3",
				"data-testid": u(e.path || "root")
			}, [e.node.entries.length === 0 ? (N(), w("p", Te, L(z(n)("impex.editor.empty_object")), 1)) : C("", !0), (N(!0), w(b, null, I(e.node.entries, (e) => (N(), w("div", { key: e.key }, [z(Y)(e.value) ? (N(), S(f, {
				key: 0,
				label: e.key,
				name: i(e.key)
			}, {
				default: V(() => [O(_e, {
					node: e.value,
					label: i(e.key),
					testid: u(i(e.key))
				}, null, 8, [
					"node",
					"label",
					"testid"
				])]),
				_: 2
			}, 1032, ["label", "name"])) : (N(), w("section", Ee, [O(m, {
				variant: "ghost",
				color: "neutral",
				block: "",
				class: "justify-start font-medium",
				icon: z(r).has(i(e.key)) ? "i-lucide-chevron-right" : "i-lucide-chevron-down",
				"aria-expanded": !z(r).has(i(e.key)),
				"data-testid": `${u(i(e.key))}-toggle`,
				onClick: (t) => o(i(e.key))
			}, {
				default: V(() => [D(L(e.key) + " ", 1), T("span", De, L(e.value.kind === "array" ? z(n)("impex.editor.items", { count: e.value.items.length }) : z(n)("impex.editor.fields", { count: e.value.kind === "object" ? e.value.entries.length : 0 })), 1)]),
				_: 2
			}, 1032, [
				"icon",
				"aria-expanded",
				"data-testid",
				"onClick"
			]), z(r).has(i(e.key)) ? C("", !0) : (N(), w("div", Oe, [O(g, {
				node: e.value,
				path: i(e.key)
			}, null, 8, ["node", "path"])]))]))]))), 128))], 8, we)) : e.node.kind === "array" && z(de)(e.node) ? (N(), S(Ce, {
				key: 2,
				node: e.node,
				path: e.path
			}, null, 8, ["node", "path"])) : e.node.kind === "array" ? (N(), w("div", {
				key: 3,
				class: "space-y-2",
				"data-testid": u(e.path || "root")
			}, [
				e.node.items.length === 0 ? (N(), w("p", Ae, L(z(n)("impex.editor.empty_list")), 1)) : C("", !0),
				(N(!0), w(b, null, I(e.node.items, (t, r) => (N(), w("div", {
					key: r,
					class: "flex items-start gap-2"
				}, [
					T("span", je, L(r + 1), 1),
					T("div", { class: M(["min-w-0 flex-1", z(Y)(t) ? "" : "rounded-md border border-default p-3"]) }, [O(g, {
						node: t,
						path: a(r)
					}, null, 8, ["node", "path"])], 2),
					O(m, {
						size: "xs",
						variant: "ghost",
						color: "neutral",
						icon: "i-lucide-arrow-up",
						disabled: r === 0,
						"aria-label": z(n)("impex.editor.move_item_up", { number: r + 1 }),
						"data-testid": `${u(a(r))}-up`,
						onClick: (e) => l(r, -1)
					}, null, 8, [
						"disabled",
						"aria-label",
						"data-testid",
						"onClick"
					]),
					O(m, {
						size: "xs",
						variant: "ghost",
						color: "neutral",
						icon: "i-lucide-arrow-down",
						disabled: r === e.node.items.length - 1,
						"aria-label": z(n)("impex.editor.move_item_down", { number: r + 1 }),
						"data-testid": `${u(a(r))}-down`,
						onClick: (e) => l(r, 1)
					}, null, 8, [
						"disabled",
						"aria-label",
						"data-testid",
						"onClick"
					]),
					O(m, {
						size: "xs",
						variant: "ghost",
						color: "error",
						icon: "i-lucide-trash-2",
						"aria-label": z(n)("impex.editor.remove_item", { number: r + 1 }),
						"data-testid": `${u(a(r))}-remove`,
						onClick: (e) => c(r)
					}, null, 8, [
						"aria-label",
						"data-testid",
						"onClick"
					])
				]))), 128)),
				O(m, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-plus",
					"data-testid": `${u(e.path || "root")}-add`,
					onClick: s
				}, {
					default: V(() => [D(L(z(n)("impex.editor.add_item")), 1)]),
					_: 1
				}, 8, ["data-testid"])
			], 8, ke)) : C("", !0);
		};
	}
}), Ne = {
	class: "space-y-3",
	"data-testid": "impex-body-editor"
}, Pe = { class: "text-sm text-muted" }, Fe = {
	class: "max-h-[40rem] overflow-auto",
	"data-testid": "impex-json-form"
}, Ie = /* @__PURE__ */ k({
	__name: "ImpexBodyEditor",
	props: /*@__PURE__*/ j({ document: {} }, {
		modelValue: { required: !0 },
		modelModifiers: {}
	}),
	emits: ["update:modelValue"],
	setup(e) {
		let t = e, n = B(e, "modelValue"), { t: r } = H(), i = F(structuredClone(R(t.document))), a = A(structuredClone(R(t.document)).root);
		return ie(i, (e) => {
			n.value = ue(e, a);
		}, { deep: !0 }), (e, t) => (N(), w("div", Ne, [T("p", Pe, L(z(r)("impex.editor.json_hint")), 1), T("div", Fe, [O(Me, {
			node: z(i).root,
			path: ""
		}, null, 8, ["node"])])]));
	}
});
function Le(e) {
	let t = G(e);
	return t === null ? {
		editable: !1,
		reason: "not_json"
	} : Q(t.root) <= 5e3 ? {
		editable: !0,
		document: t
	} : {
		editable: !1,
		reason: "too_complex"
	};
}
// src/components/editor/changeSummary.ts
function $(e) {
	return e.reduce((t, n, r) => {
		if ("row" in n) return `${t}${t === "" ? "" : " "}row ${n.row}`;
		let i = e[r - 1];
		return t === "" ? n.key : `${t}${i !== void 0 && "row" in i ? " " : "."}${n.key}`;
	}, "");
}
function Re(e, t) {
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
function ze(e, t, n, r, i, a) {
	let o = e.map(n), s = t.map(n);
	if (o.join("\0") === s.join("\0")) return [];
	if (o.length === s.length && [...o].sort().join("\0") === [...s].sort().join("\0")) return [{
		kind: "reordered",
		path: $(r)
	}];
	let c = [];
	for (let n of Re(o, s)) {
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
function Be(e) {
	switch (e.kind) {
		case "number": return e.raw;
		case "boolean": return e.value ? "true" : "false";
		case "null": return "null";
		default: return null;
	}
}
function Ve(e, t, n = []) {
	if (J(e) === J(t)) return [];
	if (e.kind === "object" && t.kind === "object") {
		let r = [];
		for (let i of e.entries) {
			let e = t.entries.find((e) => e.key === i.key);
			r.push(...e === void 0 ? [{
				kind: "removed",
				path: $([...n, { key: i.key }])
			}] : Ve(i.value, e.value, [...n, { key: i.key }]));
		}
		for (let i of t.entries) e.entries.some((e) => e.key === i.key) || r.push({
			kind: "added",
			path: $([...n, { key: i.key }])
		});
		return r;
	}
	if (e.kind === "array" && t.kind === "array") return ze(e.items, t.items, J, n, (e, t, n) => Ve(e, t, n), He);
	let r = Be(e), i = Be(t);
	return Y(e) && Y(t) && r !== null && i !== null ? [{
		kind: "value",
		path: $(n),
		before: r,
		after: i
	}] : [{
		kind: "changed",
		path: $(n)
	}];
}
function He(e, t) {
	return e.kind !== "object" || t.kind !== "object" ? e.kind === t.kind || Y(e) && Y(t) : e.entries.some((e) => t.entries.some((t) => t.key === e.key && J(t.value) === J(e.value)));
}
function Ue(e, t) {
	let n = G(e), r = G(t);
	return n && r ? Ve(n.root, r.root) : null;
}
function We(e, t) {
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
var Ge = {
	class: "space-y-4",
	"data-testid": "impex-message"
}, Ke = {
	key: 0,
	class: "space-y-4"
}, qe = { class: "font-mono" }, Je = { class: "font-medium" }, Ye = { class: "space-y-3" }, Xe = {
	key: 3,
	class: "space-y-3",
	"data-testid": "impex-replay-review-step"
}, Ze = {
	key: 0,
	class: "text-sm text-muted",
	"data-testid": "impex-replay-unchanged"
}, Qe = { class: "text-sm font-medium" }, $e = {
	class: "list-disc space-y-1 pl-5 text-sm",
	"data-testid": "impex-replay-changes"
}, et = { class: "flex flex-wrap justify-end gap-2" }, tt = { class: "font-medium" }, nt = { class: "space-y-1 text-sm" }, rt = { class: "text-muted" }, it = { class: "font-medium" }, at = { class: "overflow-x-auto text-xs" }, ot = { class: "font-medium" }, st = {
	class: "overflow-x-auto whitespace-pre-wrap text-xs",
	"data-testid": "impex-message-body"
}, ct = {
	key: 0,
	class: "mt-2 text-sm text-muted"
}, lt = { class: "font-medium" }, ut = {
	class: "overflow-x-auto whitespace-pre-wrap text-xs",
	"data-testid": "impex-message-response"
}, dt = { class: "font-medium" }, ft = { class: "overflow-x-auto text-xs" }, pt = /* @__PURE__ */ k({
	__name: "[message]",
	setup(h) {
		let { t: g } = H(), _ = oe(), v = x(() => String(_.params.message ?? "")), y = n(async (e) => u(await e.GET("/messages/{message}", { params: { path: { message: v.value } } })).data, v), E = n(async (e) => u(await e.GET("/messages/{message}/body", { params: { path: { message: v.value } } })).data, v), k = n(async (e) => u(await e.GET("/messages", { params: { query: { replayed_from: v.value } } })).data, v), A = o(), j = F("closed"), M = F(""), P = x(() => {
			let e = y.data.value?.signature_valid;
			return g(e === !0 ? "impex.message.verified" : e === !1 ? "impex.message.bad_signature" : "impex.message.unsigned");
		}), ne = x(() => {
			let e = y.data.value;
			return e ? [
				{
					key: "when",
					label: g("impex.messages.when"),
					value: i(e.occurred_at)
				},
				{
					key: "transport",
					label: g("impex.messages.transport"),
					value: e.transport
				},
				{
					key: "status_code",
					label: g("impex.messages.status_code"),
					value: e.status_code
				},
				{
					key: "duration",
					label: g("impex.message.duration"),
					value: e.duration_ms === null ? null : g("impex.message.milliseconds", { count: e.duration_ms })
				},
				{
					key: "size",
					label: g("impex.message.size"),
					value: g("impex.message.bytes", { count: e.bytes })
				},
				{
					key: "signature",
					label: g("impex.message.signature"),
					value: P.value,
					testid: "impex-message-signature"
				},
				...e.direction === "outbound" && e.started_run_id ? [{
					key: "sent_at",
					label: g("impex.message.sent_at"),
					value: i(e.sent_at) ?? g("impex.message.not_sent"),
					testid: "impex-message-sent-at"
				}] : [],
				...e.started_run_id ? [{
					key: "started_run",
					label: g("impex.message.started_run"),
					wide: !0
				}] : [],
				...e.run_id ? [{
					key: "run",
					label: g("impex.message.run"),
					wide: !0
				}] : [],
				...e.replayed_from_id ? [{
					key: "replay_of",
					label: g("impex.replay.replay_of"),
					value: e.replayed_from_id,
					href: r(e.replayed_from_id),
					mono: !0,
					testid: "impex-message-replay-of"
				}, {
					key: "body_edited",
					label: g("impex.replay.body_edited"),
					value: e.body_edited ? g("impex.replay.yes") : g("impex.replay.no")
				}] : []
			] : [];
		}), R = x(() => E.data.value?.body ?? ""), B = x(() => E.data.value?.editable ? Le(R.value) : null), ie = x(() => E.data.value?.available === !0 && E.data.value.reason !== "not_json" && E.data.value.reason !== "binary"), U = x(() => {
			let e = E.data.value;
			return e ? e.editable ? B.value?.editable === !1 ? g(`impex.replay.reasons.${B.value.reason}`) : null : e.reason === "too_large" ? g("impex.replay.too_large", {
				bytes: e.bytes,
				max: e.editable_max_bytes
			}) : g(`impex.replay.reasons.${e.reason ?? "not_kept"}`) : null;
		}), W = x(() => G(M.value) !== null), se = x(() => M.value !== R.value), K = x(() => new TextEncoder().encode(M.value).length > (E.data.value?.editable_max_bytes ?? Infinity)), ce = x(() => Ue(R.value, M.value) ?? []);
		function q(e) {
			j.value = e;
		}
		function le() {
			A.reset(), M.value = R.value, j.value = "editing";
		}
		async function J(e) {
			let t = y.client;
			t && await A.run(async () => u(await t.POST("/messages/{message}/replay", {
				params: { path: { message: v.value } },
				body: e === void 0 ? {} : { body: e }
			})).data, async (e) => (j.value = "closed", await k.reload(), g("impex.replay.done", { id: e.id })));
		}
		return (n, o) => {
			let u = p, h = l, _ = d, x = m, P = ee, F = s, R = f, H = c;
			return N(), w("div", Ge, [O(H, {
				"screen-key": "impex.message",
				record: z(v)
			}, {
				default: V(() => [O(t, {
					error: z(y).error.value,
					ready: z(y).data.value !== null
				}, {
					default: V(() => [z(y).data.value ? (N(), w("div", Ke, [
						O(h, { title: `${z(g)(`impex.directions.${z(y).data.value.direction}`)} · ${z(y).data.value.channel}` }, {
							meta: V(() => [T("p", qe, L(z(y).data.value.method) + " " + L(z(y).data.value.endpoint), 1)]),
							default: V(() => [z(ie) ? (N(), w(b, { key: 0 }, [O(u, {
								variant: "outline",
								icon: "i-lucide-rotate-cw",
								loading: z(A).busy.value,
								"data-testid": "impex-message-retry",
								onClick: o[0] ||= (e) => J()
							}, {
								default: V(() => [D(L(z(g)("impex.replay.retry")), 1)]),
								_: 1
							}, 8, ["loading"]), z(B)?.editable ? (N(), S(u, {
								key: 0,
								variant: "outline",
								icon: "i-lucide-pencil",
								disabled: z(j) !== "closed",
								"data-testid": "impex-message-edit",
								onClick: le
							}, {
								default: V(() => [D(L(z(g)("impex.replay.edit")), 1)]),
								_: 1
							}, 8, ["disabled"])) : C("", !0)], 64)) : C("", !0)]),
							_: 1
						}, 8, ["title"]),
						O(e, { action: z(A) }, null, 8, ["action"]),
						z(U) ? (N(), S(_, {
							key: 0,
							color: "neutral",
							variant: "subtle",
							icon: "i-lucide-info",
							description: z(U),
							"data-testid": "impex-message-not-editable"
						}, null, 8, ["description"])) : C("", !0),
						z(j) === "closed" ? C("", !0) : (N(), S(x, {
							key: 1,
							"data-testid": "impex-replay-editor"
						}, {
							header: V(() => [T("h2", Je, L(z(g)("impex.replay.edit_title")), 1)]),
							footer: V(() => [T("div", et, [O(u, {
								variant: "ghost",
								"data-testid": "impex-replay-cancel",
								onClick: o[2] ||= (e) => q("closed")
							}, {
								default: V(() => [D(L(z(g)("impex.common.cancel")), 1)]),
								_: 1
							}), z(j) === "editing" ? (N(), S(u, {
								key: 0,
								disabled: !z(W) || z(K),
								"data-testid": "impex-replay-review",
								onClick: o[3] ||= (e) => q("reviewing")
							}, {
								default: V(() => [D(L(z(g)("impex.replay.review")), 1)]),
								_: 1
							}, 8, ["disabled"])) : (N(), w(b, { key: 1 }, [O(u, {
								variant: "outline",
								"data-testid": "impex-replay-back",
								onClick: o[4] ||= (e) => q("editing")
							}, {
								default: V(() => [D(L(z(g)("impex.replay.back")), 1)]),
								_: 1
							}), O(u, {
								icon: "i-lucide-send",
								disabled: !z(W) || z(K),
								loading: z(A).busy.value,
								"data-testid": "impex-replay-send",
								onClick: o[5] ||= (e) => J(z(M))
							}, {
								default: V(() => [D(L(z(g)("impex.replay.send")), 1)]),
								_: 1
							}, 8, ["disabled", "loading"])], 64))])]),
							default: V(() => [T("div", Ye, [
								z(B)?.editable ? ae((N(), S(Ie, {
									key: 0,
									modelValue: z(M),
									"onUpdate:modelValue": o[1] ||= (e) => te(M) ? M.value = e : null,
									document: z(B).document
								}, null, 8, ["modelValue", "document"])), [[re, z(j) === "editing"]]) : C("", !0),
								z(W) ? C("", !0) : (N(), S(_, {
									key: 1,
									color: "error",
									variant: "subtle",
									icon: "i-lucide-circle-alert",
									description: z(g)("impex.replay.invalid"),
									"data-testid": "impex-replay-invalid"
								}, null, 8, ["description"])),
								z(K) ? (N(), S(_, {
									key: 2,
									color: "error",
									variant: "subtle",
									icon: "i-lucide-circle-alert",
									description: z(g)("impex.replay.too_large_edit", { max: z(E).data.value?.editable_max_bytes ?? 0 }),
									"data-testid": "impex-replay-over-limit"
								}, null, 8, ["description"])) : C("", !0),
								z(j) === "reviewing" ? (N(), w("div", Xe, [z(se) ? (N(), w(b, { key: 1 }, [T("h3", Qe, L(z(g)("impex.replay.changes_title")), 1), T("ul", $e, [(N(!0), w(b, null, I(z(ce), (e, t) => (N(), w("li", { key: t }, L(z(We)(e, z(g))), 1))), 128))])], 64)) : (N(), w("p", Ze, L(z(g)("impex.replay.unchanged")), 1))])) : C("", !0)
							])]),
							_: 1
						})),
						O(x, null, {
							default: V(() => [O(F, {
								items: z(ne),
								columns: 2,
								empty: z(g)("impex.common.none"),
								"data-testid": "impex-message-details"
							}, {
								started_run: V(() => [O(P, {
									to: z(a)(z(y).data.value.started_run_id ?? ""),
									class: "atrium-mono",
									"data-testid": "impex-message-started-run"
								}, {
									default: V(() => [D(L(z(y).data.value.started_run_id), 1)]),
									_: 1
								}, 8, ["to"])]),
								run: V(() => [O(P, {
									to: z(a)(z(y).data.value.run_id ?? ""),
									class: "atrium-mono",
									"data-testid": "impex-message-run"
								}, {
									default: V(() => [D(L(z(y).data.value.run_id), 1)]),
									_: 1
								}, 8, ["to"])]),
								_: 1
							}, 8, ["items", "empty"])]),
							_: 1
						}),
						z(k).data.value?.length ? (N(), S(x, {
							key: 2,
							"data-testid": "impex-message-replays"
						}, {
							header: V(() => [T("h2", tt, L(z(g)("impex.replay.replays")), 1)]),
							default: V(() => [T("ul", nt, [(N(!0), w(b, null, I(z(k).data.value, (e) => (N(), w("li", {
								key: e.id,
								class: "flex flex-wrap items-center gap-2"
							}, [
								O(P, {
									to: z(r)(e.id),
									class: "atrium-mono",
									"data-testid": `impex-message-replay-${e.id}`
								}, {
									default: V(() => [D(L(e.id), 1)]),
									_: 2
								}, 1032, ["to", "data-testid"]),
								T("span", rt, L(z(i)(e.occurred_at)), 1),
								e.body_edited ? (N(), S(R, {
									key: 0,
									color: "warning",
									variant: "subtle"
								}, {
									default: V(() => [D(L(z(g)("impex.replay.edited")), 1)]),
									_: 1
								})) : C("", !0),
								e.status_code === null ? C("", !0) : (N(), S(R, {
									key: 1,
									color: e.status_code >= 400 ? "error" : "success",
									variant: "subtle"
								}, {
									default: V(() => [D(L(e.status_code), 1)]),
									_: 2
								}, 1032, ["color"]))
							]))), 128))])]),
							_: 1
						})) : C("", !0),
						z(y).data.value.headers && Object.keys(z(y).data.value.headers).length ? (N(), S(x, { key: 3 }, {
							header: V(() => [T("h2", it, L(z(g)("impex.message.headers")), 1)]),
							default: V(() => [T("pre", at, L(JSON.stringify(z(y).data.value.headers, null, 2)), 1)]),
							_: 1
						})) : C("", !0),
						O(x, null, {
							header: V(() => [T("h2", ot, L(z(g)("impex.message.body")), 1)]),
							default: V(() => [T("pre", st, L(z(y).data.value.body_preview || z(g)("impex.message.empty_body")), 1), z(y).data.value.body_artifact_id ? (N(), w("p", ct, L(z(g)("impex.message.body_on_disk", { id: z(y).data.value.body_artifact_id })), 1)) : C("", !0)]),
							_: 1
						}),
						z(y).data.value.response_preview ? (N(), S(x, { key: 4 }, {
							header: V(() => [T("h2", lt, L(z(g)("impex.message.response")), 1)]),
							default: V(() => [T("pre", ut, L(z(y).data.value.response_preview), 1)]),
							_: 1
						})) : C("", !0),
						z(y).data.value.error ? (N(), S(x, { key: 5 }, {
							header: V(() => [T("h2", dt, L(z(g)("impex.run.error")), 1)]),
							default: V(() => [T("pre", ft, L(JSON.stringify(z(y).data.value.error, null, 2)), 1)]),
							_: 1
						})) : C("", !0)
					])) : C("", !0)]),
					_: 1
				}, 8, ["error", "ready"])]),
				_: 1
			}, 8, ["record"])]);
		};
	}
});
export { pt as default };
