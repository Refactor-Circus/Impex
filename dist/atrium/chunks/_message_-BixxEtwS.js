import { t as e } from "./ImpexFlash-0zPnKlOX.js";
import { t } from "./ImpexState-C2BI291k.js";
import { S as n, g as r, p as i, w as a, y as o } from "./shared-_UUfUMm3.js";
import { AtriumDetails as s, AtriumIntegrationScreen as c, AtriumPageHeader as l, integrationData as u } from "@refactor-circus/atrium";
import { UAlert as ee, UBadge as d, UButton as f, UCard as p, UFormField as m, UInput as h, ULink as te, USwitch as g, UTable as _, UTextarea as v } from "@refactor-circus/atrium/ui";
import { Fragment as y, computed as b, createBlock as x, createCommentVNode as S, createElementBlock as C, createElementVNode as w, createSlots as T, createTextVNode as E, createVNode as D, defineComponent as O, isRef as ne, markRaw as k, mergeModels as A, normalizeClass as j, openBlock as M, reactive as N, ref as P, renderList as F, resolveComponent as re, toDisplayString as I, toRaw as L, unref as R, useModel as z, vShow as ie, watch as ae, withCtx as B, withDirectives as oe } from "vue";
import { useI18n as V } from "vue-i18n";
import { useRoute as se } from "vue-router";
// src/components/editor/jsonDocument.ts
var H = /^-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?$/, U = class {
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
function ce(e) {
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
function W(e) {
	try {
		return {
			source: e,
			style: ce(e),
			root: new U(e).document()
		};
	} catch {
		return null;
	}
}
function G(e, t) {
	return t && e.raw !== void 0 && JSON.parse(e.raw) === e.value ? e.raw : JSON.stringify(e.value);
}
function le(e, t) {
	return t && e.rawKey !== void 0 && JSON.parse(e.rawKey) === e.key ? e.rawKey : JSON.stringify(e.key);
}
function K(e, t, n, r) {
	switch (e.kind) {
		case "string": return G(e, r);
		case "number": return e.raw;
		case "boolean": return e.value ? "true" : "false";
		case "null": return "null";
	}
	let i = e.kind === "object" ? e.entries.map((e) => `${le(e, r)}${t.colon}${K(e.value, t, n + 1, r)}`) : e.items.map((e) => K(e, t, n + 1, r)), [a, o] = e.kind === "object" ? ["{", "}"] : ["[", "]"];
	if (i.length === 0) return a + o;
	if (t.indent === null) return a + i.join(t.comma) + o;
	let s = t.eol + t.indent.repeat(n + 1);
	return a + s + i.join(`,${s}`) + t.eol + t.indent.repeat(n) + o;
}
var ue = {
	indent: null,
	colon: ":",
	comma: ",",
	eol: "\n",
	leading: "",
	trailing: ""
};
function q(e) {
	return K(e, ue, 0, !1);
}
function de(e, t) {
	let n = t ?? W(e.source)?.root;
	return n !== void 0 && q(n) === q(e.root) ? e.source : e.style.leading + K(e.root, e.style, 0, !0) + e.style.trailing;
}
function J(e) {
	return e.kind !== "object" && e.kind !== "array";
}
function fe(e) {
	return e.kind === "array" && e.items.length > 0 && e.items.every((e) => e.kind === "object");
}
function pe(e) {
	let t = [];
	for (let n of e) if (n.kind === "object") for (let e of n.entries) t.includes(e.key) || t.push(e.key);
	return t;
}
function Y(e, t) {
	return e.kind === "object" ? e.entries.find((e) => e.key === t) : void 0;
}
function X(e) {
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
				value: X(e.value)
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
function me(e) {
	return {
		kind: "object",
		entries: pe(e).map((t) => ({
			key: t,
			value: X(e.map((e) => Y(e, t)?.value).find((e) => e !== void 0))
		}))
	};
}
function Z(e) {
	return 1 + (e.kind === "object" ? e.entries.reduce((e, t) => e + Z(t.value), 0) : e.kind === "array" ? e.items.reduce((e, t) => e + Z(t), 0) : 0);
}
function he(e, t, n) {
	let r = t + n;
	if (t < 0 || t >= e.length || r < 0 || r >= e.length) return;
	let [i] = e.splice(t, 1);
	e.splice(r, 0, i);
}
// src/components/editor/ImpexJsonScalar.vue?vue&type=script&setup=true&lang.ts
var ge = { class: "min-w-0" }, _e = {
	key: 0,
	class: "mt-1 text-xs text-error"
}, Q = /* @__PURE__ */ O({
	__name: "ImpexJsonScalar",
	props: {
		node: {},
		label: {},
		testid: {}
	},
	setup(e) {
		let t = e, { t: n } = V(), r = b(() => t.node.kind === "number" && !H.test(t.node.raw));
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
			let c = v, l = h, u = g, ee = d;
			return M(), C("div", ge, [e.node.kind === "string" && /[\r\n]/.test(e.node.value) ? (M(), x(c, {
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
			]), R(r) ? (M(), C("p", _e, I(R(n)("impex.editor.not_a_number")), 1)) : S("", !0)], 64)) : e.node.kind === "boolean" ? (M(), x(u, {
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
			])) : (M(), x(ee, {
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
}), ve = ["data-testid"], ye = { class: "flex gap-1" }, be = ["aria-label", "data-testid"], xe = { class: "flex items-center justify-between gap-2" }, Se = { class: "text-sm font-medium" }, Ce = /* @__PURE__ */ O({
	__name: "ImpexJsonTable",
	props: {
		node: {},
		path: {}
	},
	setup(e) {
		let t = e, { t: n } = V(), r = b(() => pe(t.node.items)), i = b(() => [...r.value.map((e, t) => ({
			id: `c${t}`,
			header: e
		})), {
			id: "actions",
			header: n("impex.editor.row_actions")
		}]), a = b(() => [...t.node.items]), o = P(null), s = b(() => `impex-json-${(t.path || "root").replace(/\s+/g, "-")}`);
		function c(e, n) {
			let r = t.node.items[e];
			return r === void 0 ? void 0 : Y(r, n)?.value;
		}
		function l(e, t) {
			let n = c(e, t);
			return n !== void 0 && J(n) ? n : void 0;
		}
		function u(e, t) {
			let r = c(e, t);
			return r?.kind === "array" ? n("impex.editor.items", { count: r.items.length }) : n("impex.editor.fields", { count: r?.kind === "object" ? r.entries.length : 0 });
		}
		function ee(e, t) {
			return n("impex.editor.cell", {
				row: e + 1,
				column: t
			});
		}
		function d(e, n) {
			let r = t.node.items[e], i = t.node.items.map((e) => Y(e, n)?.value).find((e) => e !== void 0);
			r?.kind === "object" && r.entries.push({
				key: n,
				value: X(i)
			});
		}
		function p(e, t) {
			o.value = {
				row: e,
				key: t
			};
		}
		function m() {
			o.value = null;
		}
		function h() {
			t.node.items.push(me(t.node.items));
		}
		function te(e) {
			o.value = null, t.node.items.splice(e, 1);
		}
		function g(e, n) {
			o.value = null, he(t.node.items, e, n);
		}
		let v = b(() => o.value === null ? void 0 : c(o.value.row, o.value.key));
		return (t, y) => {
			let b = f, O = _;
			return M(), C("div", {
				class: "space-y-2",
				"data-testid": `${R(s)}-table`
			}, [
				D(O, {
					data: R(a),
					columns: R(i),
					class: "rounded-md border border-default"
				}, T({
					"actions-cell": B(({ row: t }) => [w("div", ye, [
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
					fn: B(({ row: t }) => [l(t.index, e) ? (M(), x(Q, {
						key: 0,
						node: l(t.index, e),
						label: ee(t.index, e),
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
						onClick: (n) => p(t.index, e)
					}, {
						default: B(() => [E(I(u(t.index, e)), 1)]),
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
						onClick: (n) => d(t.index, e)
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
					default: B(() => [E(I(R(n)("impex.editor.add_row")), 1)]),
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
				}, [w("div", xe, [w("h3", Se, I(R(n)("impex.editor.nested_title", {
					row: R(o).row + 1,
					column: R(o).key
				})), 1), D(b, {
					size: "xs",
					variant: "ghost",
					icon: "i-lucide-x",
					"data-testid": `${R(s)}-nested-close`,
					onClick: m
				}, {
					default: B(() => [E(I(R(n)("impex.editor.close")), 1)]),
					_: 1
				}, 8, ["data-testid"])]), D(Me, {
					node: R(v),
					path: `${e.path}${e.path === "" ? "" : " "}row ${R(o).row + 1} ${R(o).key}`
				}, null, 8, ["node", "path"])], 8, be)) : S("", !0)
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
}, je = { class: "w-8 shrink-0 pt-1.5 text-right text-xs text-muted" }, Me = /* @__PURE__ */ O({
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
			t.node.kind === "array" && t.node.items.push(X(t.node.items[0]));
		}
		function c(e) {
			t.node.kind === "array" && t.node.items.splice(e, 1);
		}
		function l(e, n) {
			t.node.kind === "array" && he(t.node.items, e, n);
		}
		function u(e) {
			return `impex-json-${e.replace(/\s+/g, "-")}`;
		}
		return (t, ee) => {
			let d = m, p = f, h = re("ImpexJsonNode", !0);
			return R(J)(e.node) ? (M(), x(Q, {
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
			}, [e.node.entries.length === 0 ? (M(), C("p", Te, I(R(n)("impex.editor.empty_object")), 1)) : S("", !0), (M(!0), C(y, null, F(e.node.entries, (e) => (M(), C("div", { key: e.key }, [R(J)(e.value) ? (M(), x(d, {
				key: 0,
				label: e.key,
				name: i(e.key)
			}, {
				default: B(() => [D(Q, {
					node: e.value,
					label: i(e.key),
					testid: u(i(e.key))
				}, null, 8, [
					"node",
					"label",
					"testid"
				])]),
				_: 2
			}, 1032, ["label", "name"])) : (M(), C("section", Ee, [D(p, {
				variant: "ghost",
				color: "neutral",
				block: "",
				class: "justify-start font-medium",
				icon: R(r).has(i(e.key)) ? "i-lucide-chevron-right" : "i-lucide-chevron-down",
				"aria-expanded": !R(r).has(i(e.key)),
				"data-testid": `${u(i(e.key))}-toggle`,
				onClick: (t) => o(i(e.key))
			}, {
				default: B(() => [E(I(e.key) + " ", 1), w("span", De, I(e.value.kind === "array" ? R(n)("impex.editor.items", { count: e.value.items.length }) : R(n)("impex.editor.fields", { count: e.value.kind === "object" ? e.value.entries.length : 0 })), 1)]),
				_: 2
			}, 1032, [
				"icon",
				"aria-expanded",
				"data-testid",
				"onClick"
			]), R(r).has(i(e.key)) ? S("", !0) : (M(), C("div", Oe, [D(h, {
				node: e.value,
				path: i(e.key)
			}, null, 8, ["node", "path"])]))]))]))), 128))], 8, we)) : e.node.kind === "array" && R(fe)(e.node) ? (M(), x(Ce, {
				key: 2,
				node: e.node,
				path: e.path
			}, null, 8, ["node", "path"])) : e.node.kind === "array" ? (M(), C("div", {
				key: 3,
				class: "space-y-2",
				"data-testid": u(e.path || "root")
			}, [
				e.node.items.length === 0 ? (M(), C("p", Ae, I(R(n)("impex.editor.empty_list")), 1)) : S("", !0),
				(M(!0), C(y, null, F(e.node.items, (t, r) => (M(), C("div", {
					key: r,
					class: "flex items-start gap-2"
				}, [
					w("span", je, I(r + 1), 1),
					w("div", { class: j(["min-w-0 flex-1", R(J)(t) ? "" : "rounded-md border border-default p-3"]) }, [D(h, {
						node: t,
						path: a(r)
					}, null, 8, ["node", "path"])], 2),
					D(p, {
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
					D(p, {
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
					D(p, {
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
				D(p, {
					size: "xs",
					variant: "outline",
					icon: "i-lucide-plus",
					"data-testid": `${u(e.path || "root")}-add`,
					onClick: s
				}, {
					default: B(() => [E(I(R(n)("impex.editor.add_item")), 1)]),
					_: 1
				}, 8, ["data-testid"])
			], 8, ke)) : S("", !0);
		};
	}
}), Ne = {
	class: "space-y-3",
	"data-testid": "impex-body-editor"
}, Pe = { class: "text-sm text-muted" }, Fe = {
	class: "max-h-[40rem] overflow-auto",
	"data-testid": "impex-json-form"
}, Ie = /* @__PURE__ */ O({
	__name: "ImpexBodyEditor",
	props: /*@__PURE__*/ A({ document: {} }, {
		modelValue: { required: !0 },
		modelModifiers: {}
	}),
	emits: ["update:modelValue"],
	setup(e) {
		let t = e, n = z(e, "modelValue"), { t: r } = V(), i = P(structuredClone(L(t.document))), a = k(structuredClone(L(t.document)).root);
		return ae(i, (e) => {
			n.value = de(e, a);
		}, { deep: !0 }), (e, t) => (M(), C("div", Ne, [w("p", Pe, I(R(r)("impex.editor.json_hint")), 1), w("div", Fe, [D(Me, {
			node: R(i).root,
			path: ""
		}, null, 8, ["node"])])]));
	}
});
function Le(e) {
	let t = W(e);
	return t === null ? {
		editable: !1,
		reason: "not_json"
	} : Z(t.root) <= 5e3 ? {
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
	if (q(e) === q(t)) return [];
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
	if (e.kind === "array" && t.kind === "array") return ze(e.items, t.items, q, n, (e, t, n) => Ve(e, t, n), He);
	let r = Be(e), i = Be(t);
	return J(e) && J(t) && r !== null && i !== null ? [{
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
	return e.kind !== "object" || t.kind !== "object" ? e.kind === t.kind || J(e) && J(t) : e.entries.some((e) => t.entries.some((t) => t.key === e.key && q(t.value) === q(e.value)));
}
function Ue(e, t) {
	let n = W(e), r = W(t);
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
}, lt = { class: "font-medium" }, ut = { class: "overflow-x-auto text-xs" }, dt = /* @__PURE__ */ O({
	__name: "[message]",
	setup(m) {
		let { t: h } = V(), g = se(), _ = b(() => String(g.params.message ?? "")), v = a(async (e) => u(await e.GET("/messages/{message}", { params: { path: { message: _.value } } })).data, _), T = a(async (e) => u(await e.GET("/messages/{message}/body", { params: { path: { message: _.value } } })).data, _), O = a(async (e) => u(await e.GET("/messages", { params: { query: { replayed_from: _.value } } })).data, _), k = n(), A = P("closed"), j = P(""), N = b(() => {
			let e = v.data.value?.signature_valid;
			return h(e === !0 ? "impex.message.verified" : e === !1 ? "impex.message.bad_signature" : "impex.message.unsigned");
		}), re = b(() => {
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
					value: N.value,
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
		}), L = b(() => T.data.value?.body ?? ""), z = b(() => T.data.value?.editable ? Le(L.value) : null), ae = b(() => T.data.value?.available === !0 && T.data.value.reason !== "not_json" && T.data.value.reason !== "binary"), H = b(() => {
			let e = T.data.value;
			return e ? e.editable ? z.value?.editable === !1 ? h(`impex.replay.reasons.${z.value.reason}`) : null : e.reason === "too_large" ? h("impex.replay.too_large", {
				bytes: e.bytes,
				max: e.editable_max_bytes
			}) : h(`impex.replay.reasons.${e.reason ?? "not_kept"}`) : null;
		}), U = b(() => W(j.value) !== null), ce = b(() => j.value !== L.value), G = b(() => new TextEncoder().encode(j.value).length > (T.data.value?.editable_max_bytes ?? Infinity)), le = b(() => Ue(L.value, j.value) ?? []);
		function K(e) {
			A.value = e;
		}
		function ue() {
			k.reset(), j.value = L.value, A.value = "editing";
		}
		async function q(e) {
			let t = v.client;
			t && await k.run(async () => u(await t.POST("/messages/{message}/replay", {
				params: { path: { message: _.value } },
				body: e === void 0 ? {} : { body: e }
			})).data, async (e) => (A.value = "closed", await O.reload(), h("impex.replay.done", { id: e.id })));
		}
		return (n, a) => {
			let u = f, m = l, g = ee, b = p, N = te, P = s, L = d, V = c;
			return M(), C("div", Ge, [D(V, {
				"screen-key": "impex.message",
				record: R(_)
			}, {
				default: B(() => [D(t, {
					error: R(v).error.value,
					ready: R(v).data.value !== null
				}, {
					default: B(() => [R(v).data.value ? (M(), C("div", Ke, [
						D(m, { title: `${R(h)(`impex.directions.${R(v).data.value.direction}`)} · ${R(v).data.value.channel}` }, {
							meta: B(() => [w("p", qe, I(R(v).data.value.method) + " " + I(R(v).data.value.endpoint), 1)]),
							default: B(() => [R(ae) ? (M(), C(y, { key: 0 }, [D(u, {
								variant: "outline",
								icon: "i-lucide-rotate-cw",
								loading: R(k).busy.value,
								"data-testid": "impex-message-retry",
								onClick: a[0] ||= (e) => q()
							}, {
								default: B(() => [E(I(R(h)("impex.replay.retry")), 1)]),
								_: 1
							}, 8, ["loading"]), R(z)?.editable ? (M(), x(u, {
								key: 0,
								variant: "outline",
								icon: "i-lucide-pencil",
								disabled: R(A) !== "closed",
								"data-testid": "impex-message-edit",
								onClick: ue
							}, {
								default: B(() => [E(I(R(h)("impex.replay.edit")), 1)]),
								_: 1
							}, 8, ["disabled"])) : S("", !0)], 64)) : S("", !0)]),
							_: 1
						}, 8, ["title"]),
						D(e, { action: R(k) }, null, 8, ["action"]),
						R(H) ? (M(), x(g, {
							key: 0,
							color: "neutral",
							variant: "subtle",
							icon: "i-lucide-info",
							description: R(H),
							"data-testid": "impex-message-not-editable"
						}, null, 8, ["description"])) : S("", !0),
						R(A) === "closed" ? S("", !0) : (M(), x(b, {
							key: 1,
							"data-testid": "impex-replay-editor"
						}, {
							header: B(() => [w("h2", Je, I(R(h)("impex.replay.edit_title")), 1)]),
							footer: B(() => [w("div", et, [D(u, {
								variant: "ghost",
								"data-testid": "impex-replay-cancel",
								onClick: a[2] ||= (e) => K("closed")
							}, {
								default: B(() => [E(I(R(h)("impex.common.cancel")), 1)]),
								_: 1
							}), R(A) === "editing" ? (M(), x(u, {
								key: 0,
								disabled: !R(U) || R(G),
								"data-testid": "impex-replay-review",
								onClick: a[3] ||= (e) => K("reviewing")
							}, {
								default: B(() => [E(I(R(h)("impex.replay.review")), 1)]),
								_: 1
							}, 8, ["disabled"])) : (M(), C(y, { key: 1 }, [D(u, {
								variant: "outline",
								"data-testid": "impex-replay-back",
								onClick: a[4] ||= (e) => K("editing")
							}, {
								default: B(() => [E(I(R(h)("impex.replay.back")), 1)]),
								_: 1
							}), D(u, {
								icon: "i-lucide-send",
								disabled: !R(U) || R(G),
								loading: R(k).busy.value,
								"data-testid": "impex-replay-send",
								onClick: a[5] ||= (e) => q(R(j))
							}, {
								default: B(() => [E(I(R(h)("impex.replay.send")), 1)]),
								_: 1
							}, 8, ["disabled", "loading"])], 64))])]),
							default: B(() => [w("div", Ye, [
								R(z)?.editable ? oe((M(), x(Ie, {
									key: 0,
									modelValue: R(j),
									"onUpdate:modelValue": a[1] ||= (e) => ne(j) ? j.value = e : null,
									document: R(z).document
								}, null, 8, ["modelValue", "document"])), [[ie, R(A) === "editing"]]) : S("", !0),
								R(U) ? S("", !0) : (M(), x(g, {
									key: 1,
									color: "error",
									variant: "subtle",
									icon: "i-lucide-circle-alert",
									description: R(h)("impex.replay.invalid"),
									"data-testid": "impex-replay-invalid"
								}, null, 8, ["description"])),
								R(G) ? (M(), x(g, {
									key: 2,
									color: "error",
									variant: "subtle",
									icon: "i-lucide-circle-alert",
									description: R(h)("impex.replay.too_large_edit", { max: R(T).data.value?.editable_max_bytes ?? 0 }),
									"data-testid": "impex-replay-over-limit"
								}, null, 8, ["description"])) : S("", !0),
								R(A) === "reviewing" ? (M(), C("div", Xe, [R(ce) ? (M(), C(y, { key: 1 }, [w("h3", Qe, I(R(h)("impex.replay.changes_title")), 1), w("ul", $e, [(M(!0), C(y, null, F(R(le), (e, t) => (M(), C("li", { key: t }, I(R(We)(e, R(h))), 1))), 128))])], 64)) : (M(), C("p", Ze, I(R(h)("impex.replay.unchanged")), 1))])) : S("", !0)
							])]),
							_: 1
						})),
						D(b, null, {
							default: B(() => [D(P, {
								items: R(re),
								columns: 2,
								empty: R(h)("impex.common.none"),
								"data-testid": "impex-message-details"
							}, {
								run: B(() => [D(N, {
									to: R(o)(R(v).data.value.run_id ?? ""),
									class: "atrium-mono",
									"data-testid": "impex-message-run"
								}, {
									default: B(() => [E(I(R(v).data.value.run_id), 1)]),
									_: 1
								}, 8, ["to"])]),
								_: 1
							}, 8, ["items", "empty"])]),
							_: 1
						}),
						R(O).data.value?.length ? (M(), x(b, {
							key: 2,
							"data-testid": "impex-message-replays"
						}, {
							header: B(() => [w("h2", tt, I(R(h)("impex.replay.replays")), 1)]),
							default: B(() => [w("ul", nt, [(M(!0), C(y, null, F(R(O).data.value, (e) => (M(), C("li", {
								key: e.id,
								class: "flex flex-wrap items-center gap-2"
							}, [
								D(N, {
									to: R(r)(e.id),
									class: "atrium-mono",
									"data-testid": `impex-message-replay-${e.id}`
								}, {
									default: B(() => [E(I(e.id), 1)]),
									_: 2
								}, 1032, ["to", "data-testid"]),
								w("span", rt, I(R(i)(e.occurred_at)), 1),
								e.body_edited ? (M(), x(L, {
									key: 0,
									color: "warning",
									variant: "subtle"
								}, {
									default: B(() => [E(I(R(h)("impex.replay.edited")), 1)]),
									_: 1
								})) : S("", !0),
								e.status_code === null ? S("", !0) : (M(), x(L, {
									key: 1,
									color: e.status_code >= 400 ? "error" : "success",
									variant: "subtle"
								}, {
									default: B(() => [E(I(e.status_code), 1)]),
									_: 2
								}, 1032, ["color"]))
							]))), 128))])]),
							_: 1
						})) : S("", !0),
						R(v).data.value.headers && Object.keys(R(v).data.value.headers).length ? (M(), x(b, { key: 3 }, {
							header: B(() => [w("h2", it, I(R(h)("impex.message.headers")), 1)]),
							default: B(() => [w("pre", at, I(JSON.stringify(R(v).data.value.headers, null, 2)), 1)]),
							_: 1
						})) : S("", !0),
						D(b, null, {
							header: B(() => [w("h2", ot, I(R(h)("impex.message.body")), 1)]),
							default: B(() => [w("pre", st, I(R(v).data.value.body_preview || R(h)("impex.message.empty_body")), 1), R(v).data.value.body_artifact_id ? (M(), C("p", ct, I(R(h)("impex.message.body_on_disk", { id: R(v).data.value.body_artifact_id })), 1)) : S("", !0)]),
							_: 1
						}),
						R(v).data.value.error ? (M(), x(b, { key: 4 }, {
							header: B(() => [w("h2", lt, I(R(h)("impex.run.error")), 1)]),
							default: B(() => [w("pre", ut, I(JSON.stringify(R(v).data.value.error, null, 2)), 1)]),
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
export { dt as default };
