import { t as e } from "./ImpexFlash-0zPnKlOX.js";
import { t } from "./ImpexState-C2BI291k.js";
import { t as n } from "./ImpexStatusBadge-0VSSxI_Q.js";
import { C as r, a as i, f as a, h as o, p as s, x as c } from "./shared-DZX6gqky.js";
import { AtriumDetails as ee, AtriumIntegrationScreen as l, AtriumPageHeader as u, AtriumState as d, integrationData as f } from "@refactor-circus/atrium";
import { UButton as p, UCard as m, UForm as te, UFormField as ne, UInput as h, ULink as g, UTable as _ } from "@refactor-circus/atrium/ui";
import { computed as v, createBlock as y, createCommentVNode as b, createElementBlock as x, createElementVNode as S, createTextVNode as C, createVNode as w, defineComponent as T, isRef as E, openBlock as D, ref as O, toDisplayString as k, unref as A, withCtx as j } from "vue";
import { useI18n as M } from "vue-i18n";
import { useRoute as N } from "vue-router";
// src/pages/subscriptions/[subscription].vue?vue&type=script&setup=true&lang.ts
var P = {
	class: "space-y-4",
	"data-testid": "impex-subscription"
}, F = {
	key: 0,
	class: "space-y-4"
}, I = { class: "truncate" }, L = { class: "font-medium" }, R = ["data-testid"], z = {
	key: 0,
	class: "text-xs text-muted"
}, B = { key: 1 }, V = /* @__PURE__ */ T({
	__name: "[subscription]",
	setup(T) {
		let { t: V } = M(), H = N(), U = v(() => String(H.params.subscription ?? "")), W = r(async (e) => f(await e.GET("/subscriptions/{subscription}", { params: { path: { subscription: U.value } } })).data, U), G = r(async (e) => f(await e.GET("/subscriptions/{subscription}/deliveries", { params: {
			path: { subscription: U.value },
			query: { per_page: 20 }
		} })).data, U), K = c(), q = O(""), J = v(() => [
			{
				accessorKey: "status",
				header: V("impex.subscriptions.status")
			},
			{
				accessorKey: "events",
				header: V("impex.subscription.events"),
				meta: i
			},
			{
				accessorKey: "duration_ms",
				header: V("impex.message.duration"),
				meta: i
			},
			{
				accessorKey: "attempted_at",
				header: V("impex.messages.when")
			}
		]), Y = v(() => a(W.data.value?.endpoint)), X = v(() => {
			let e = W.data.value?.last_error?.message;
			return typeof e == "string" ? e : null;
		}), Z = v(() => {
			let e = W.data.value;
			return e ? [
				{
					key: "topics",
					label: V("impex.subscription.topics"),
					value: e.topics.join(", ")
				},
				{
					key: "selection",
					label: V("impex.subscription.selection"),
					value: e.selection
				},
				{
					key: "format",
					label: V("impex.subscription.format"),
					value: e.format
				},
				{
					key: "endpoint",
					label: V("impex.subscriptions.endpoint"),
					value: Y.value ?? V("impex.subscriptions.feed_only")
				},
				{
					key: "cursor",
					label: V("impex.subscription.cursor"),
					value: e.cursor,
					mono: !0
				},
				{
					key: "failures",
					label: V("impex.subscriptions.failures"),
					value: e.failures,
					mono: !0
				},
				...e.paused_until ? [{
					key: "paused_until",
					label: V("impex.subscription.paused_until"),
					value: s(e.paused_until)
				}] : [],
				...X.value ? [{
					key: "last_error",
					label: V("impex.subscription.last_error"),
					value: X.value,
					wide: !0
				}] : []
			] : [];
		});
		async function Q() {
			await Promise.all([W.reload(), G.reload()]);
		}
		async function $(e, t) {
			let n = W.client;
			n && await K.run(async () => f(await n.PATCH("/subscriptions/{subscription}", {
				params: { path: { subscription: U.value } },
				body: e
			})), async () => (await Q(), t));
		}
		async function re() {
			await $({ status: "paused" }, V("impex.subscription.paused"));
		}
		async function ie() {
			await $({ status: "active" }, V("impex.subscription.resumed"));
		}
		async function ae() {
			let e = String(q.value).trim(), t = Number(e);
			e === "" || !Number.isInteger(t) || t < 0 ? K.invalid("replay_from", V("impex.subscription.replay_invalid")) : (await $({ replay_from: t }, V("impex.subscription.replaying")), q.value = "");
		}
		async function oe() {
			let e = W.client;
			e && await K.run(async () => f(await e.POST("/subscriptions/{subscription}/ping", { params: { path: { subscription: U.value } } })), async (e) => (await Q(), V("impex.subscription.ping_queued", { id: e.data.message_id })));
		}
		return (r, i) => {
			let a = p, c = u, f = ee, v = m, T = h, O = ne, M = te, N = g, H = d, X = _, Q = l;
			return D(), x("div", P, [w(Q, {
				"screen-key": "impex.subscription",
				record: A(U)
			}, {
				default: j(() => [w(t, {
					error: A(W).error.value,
					ready: A(W).data.value !== null
				}, {
					default: j(() => [A(W).data.value ? (D(), x("div", F, [
						w(c, { title: A(W).data.value.stream }, {
							title: j(() => [S("span", I, k(A(W).data.value.stream), 1), w(n, { status: A(W).data.value.status }, null, 8, ["status"])]),
							default: j(() => [A(W).data.value.status === "active" ? (D(), y(a, {
								key: 0,
								variant: "outline",
								icon: "i-lucide-pause",
								loading: A(K).busy.value,
								"data-testid": "impex-subscription-pause",
								onClick: re
							}, {
								default: j(() => [C(k(A(V)("impex.subscription.pause")), 1)]),
								_: 1
							}, 8, ["loading"])) : (D(), y(a, {
								key: 1,
								variant: "outline",
								icon: "i-lucide-play",
								loading: A(K).busy.value,
								"data-testid": "impex-subscription-resume",
								onClick: ie
							}, {
								default: j(() => [C(k(A(V)("impex.subscription.resume")), 1)]),
								_: 1
							}, 8, ["loading"])), A(Y) ? (D(), y(a, {
								key: 2,
								variant: "outline",
								icon: "i-lucide-send",
								loading: A(K).busy.value,
								"data-testid": "impex-subscription-ping",
								onClick: oe
							}, {
								default: j(() => [C(k(A(V)("impex.subscription.ping")), 1)]),
								_: 1
							}, 8, ["loading"])) : b("", !0)]),
							_: 1
						}, 8, ["title"]),
						w(e, { action: A(K) }, null, 8, ["action"]),
						w(v, null, {
							default: j(() => [w(f, {
								items: A(Z),
								columns: 2,
								empty: A(V)("impex.common.none"),
								"data-testid": "impex-subscription-details"
							}, null, 8, ["items", "empty"])]),
							_: 1
						}),
						w(v, null, {
							default: j(() => [w(M, {
								state: { replay_from: A(q) },
								class: "flex flex-wrap items-start gap-3",
								"data-testid": "impex-subscription-replay",
								onSubmit: ae
							}, {
								default: j(() => [w(O, {
									label: A(V)("impex.subscription.replay_from"),
									class: "w-48"
								}, {
									default: j(() => [w(T, {
										modelValue: A(q),
										"onUpdate:modelValue": i[0] ||= (e) => E(q) ? q.value = e : null,
										name: "replay_from",
										type: "number",
										min: "0"
									}, null, 8, ["modelValue"])]),
									_: 1
								}, 8, ["label"]), w(a, {
									type: "submit",
									icon: "i-lucide-rotate-ccw",
									loading: A(K).busy.value,
									class: "mt-field-label"
								}, {
									default: j(() => [C(k(A(V)("impex.subscription.replay")), 1)]),
									_: 1
								}, 8, ["loading"])]),
								_: 1
							}, 8, ["state"])]),
							_: 1
						}),
						w(v, null, {
							header: j(() => [S("h2", L, k(A(V)("impex.subscription.deliveries")), 1)]),
							default: j(() => [w(t, {
								error: A(G).error.value,
								ready: A(G).data.value !== null
							}, {
								default: j(() => [w(X, {
									data: A(G).data.value ?? [],
									columns: A(J),
									"data-testid": "impex-subscription-deliveries"
								}, {
									"status-cell": j(({ row: e }) => [S("span", {
										class: "flex items-center gap-1.5",
										"data-testid": `impex-delivery-${e.original.id}`
									}, [w(n, { status: e.original.status }, null, 8, ["status"]), e.original.status_code ? (D(), x("span", z, k(e.original.status_code), 1)) : b("", !0)], 8, R)]),
									"duration_ms-cell": j(({ row: e }) => [C(k(e.original.duration_ms === null ? A(V)("impex.common.none") : A(V)("impex.message.milliseconds", { count: e.original.duration_ms })), 1)]),
									"attempted_at-cell": j(({ row: e }) => [e.original.message_id ? (D(), y(N, {
										key: 0,
										to: A(o)(e.original.message_id)
									}, {
										default: j(() => [C(k(A(s)(e.original.attempted_at)), 1)]),
										_: 2
									}, 1032, ["to"])) : (D(), x("span", B, k(A(s)(e.original.attempted_at)), 1))]),
									empty: j(() => [w(H, {
										compact: "",
										title: A(V)("impex.subscription.no_deliveries"),
										"data-testid": "impex-subscription-no-deliveries"
									}, null, 8, ["title"])]),
									_: 1
								}, 8, ["data", "columns"])]),
								_: 1
							}, 8, ["error", "ready"])]),
							_: 1
						})
					])) : b("", !0)]),
					_: 1
				}, 8, ["error", "ready"])]),
				_: 1
			}, 8, ["record"])]);
		};
	}
});
export { V as default };
