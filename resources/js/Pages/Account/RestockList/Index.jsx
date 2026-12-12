import React, { useMemo, useState } from "react";
import LayoutAccount from "../../../Layouts/Account";
import { confirmDelete } from "../../../Shared/Delete";
import { formatDateOnly } from "../../../Utils/format";
import { Head, router, useForm, usePage } from "@inertiajs/react";
import useInertiaLoading from "../../../Hooks/useInertiaLoading";
import {
    Alert,
    Button,
    Card,
    Form,
    Input,
    InputNumber,
    List,
    Modal,
    Space,
    Spin,
    Table,
    Tag,
    Typography,
} from "antd";
import { DeleteOutlined, PlusOutlined } from "@ant-design/icons";

const { Title, Text } = Typography;

const MAX_SEARCH_RESULTS = 8;

const GROUPS = [
    { key: "pending", title: "Belum dibeli", state: "pending" },
    { key: "bought", title: "Sudah dibeli", state: "bought" },
    { key: "unavailable", title: "Tidak ada", state: "unavailable" },
];

function formatDateTime(value) {
    if (!value) {
        return "-";
    }
    const str = String(value).trim();
    const match = /^(\d{4})-(\d{2})-(\d{2})\s+(\d{2}):(\d{2}):(\d{2})/.exec(str);
    const date = match
        ? new Date(
              Number(match[1]),
              Number(match[2]) - 1,
              Number(match[3]),
              Number(match[4]),
              Number(match[5]),
              Number(match[6]),
          )
        : new Date(str);
    if (Number.isNaN(date.getTime())) {
        return str;
    }
    return date.toLocaleString("id-ID", {
        dateStyle: "medium",
        timeStyle: "short",
    });
}

export default function RestockListIndex() {
    const {
        list = {},
        products = [],
        can = {},
        flash = {},
        lowStockCount = 0,
        threshold = 10,
    } = usePage().props;

    const loading = useInertiaLoading();
    const [modalOpen, setModalOpen] = useState(false);
    const [productSearch, setProductSearch] = useState("");

    const form = useForm({
        product_id: null,
        name: "",
        unit: "",
        qty: 1,
        note: "",
    });

    const isClosed = list.status === "closed";
    const items = list.items || [];

    const itemsByState = useMemo(() => {
        const grouped = {
            pending: [],
            bought: [],
            unavailable: [],
        };
        for (const item of items) {
            const key = item.state || "pending";
            if (grouped[key]) {
                grouped[key].push(item);
            }
        }
        return grouped;
    }, [items]);

    const filteredProducts = useMemo(() => {
        const term = productSearch.trim().toLowerCase();
        if (!term) {
            return [];
        }
        return products
            .filter((p) => p.title?.toLowerCase().includes(term))
            .slice(0, MAX_SEARCH_RESULTS);
    }, [productSearch, products]);

    const openModal = () => {
        form.reset();
        form.clearErrors();
        setProductSearch("");
        setModalOpen(true);
    };

    const closeModal = () => {
        setModalOpen(false);
        setProductSearch("");
    };

    const selectProduct = (product) => {
        form.setData({
            product_id: product.id,
            name: "",
            unit: product.unit || "",
            qty: form.data.qty || 1,
            note: form.data.note,
        });
        setProductSearch(product.title);
        form.clearErrors();
    };

    const clearProductSelection = () => {
        form.setData("product_id", null);
        setProductSearch("");
    };

    const submitItem = () => {
        const payload = {
            product_id: form.data.product_id,
            name: form.data.product_id ? null : form.data.name || null,
            unit: form.data.unit || null,
            qty: form.data.qty,
            note: form.data.note || null,
        };

        router.post("/account/restock-list/items", payload, {
            preserveScroll: true,
            onSuccess: () => closeModal(),
            onError: (errors) => {
                form.setError(errors);
            },
        });
    };

    const handleDelete = (item) => {
        confirmDelete({
            url: `/account/restock-list/items/${item.id}`,
            title: "Hapus barang dari daftar?",
            text: `Barang "${item.product?.title || item.name}" akan dihapus dari daftar hari ini.`,
        });
    };

    const patchState = (item, state) => {
        router.patch(
            `/account/restock-list/items/${item.id}/state`,
            { state },
            { preserveScroll: true },
        );
    };

    const handleLowStock = () => {
        router.post("/account/restock-list/low-stock", {}, { preserveScroll: true });
    };

    const handleCloseList = () => {
        if (
            !window.confirm(
                "Tutup daftar belanja hari ini? Setelah ditutup, barang tidak bisa ditambah atau diubah statusnya.",
            )
        ) {
            return;
        }
        router.post("/account/restock-list/close", {}, { preserveScroll: true });
    };

    const displayName = (item) => {
        if (item.product?.title) {
            return item.product.title;
        }
        return item.name || "-";
    };

    const renderStockLine = (item) => {
        if (!item.product) {
            return null;
        }
        const stock = item.product.stock ?? 0;
        const unit = item.product.unit || "";
        const isLow = Number(stock) <= Number(threshold);
        return (
            <Space size={4} wrap>
                <Text type="secondary" style={{ fontSize: 12 }}>
                    Stok sekarang:
                </Text>
                {isLow ? (
                    <Tag color="red" style={{ margin: 0, fontSize: 11 }}>
                        {stock} {unit}
                    </Tag>
                ) : (
                    <Text type="secondary" style={{ fontSize: 12 }}>
                        {stock} {unit}
                    </Text>
                )}
            </Space>
        );
    };

    const buildColumns = (groupState) => {
        const showCheckActions = can.check && !isClosed;

        return [
            {
                title: "No.",
                width: 56,
                align: "center",
                render: (_, __, index) => index + 1,
            },
            {
                title: "Nama Barang",
                render: (_, record) => (
                    <Space direction="vertical" size={0}>
                        <Text strong>{displayName(record)}</Text>
                        {record.product && (
                            <>
                                <Text type="secondary" style={{ fontSize: 11 }}>
                                    Produk master
                                </Text>
                                {renderStockLine(record)}
                            </>
                        )}
                    </Space>
                ),
            },
            {
                title: "Satuan",
                dataIndex: "unit",
                width: 90,
                render: (value, record) =>
                    value || record.product?.unit || "-",
            },
            {
                title: "Qty",
                dataIndex: "qty",
                width: 72,
                align: "center",
            },
            {
                title: "Catatan",
                dataIndex: "note",
                responsive: ["md"],
                render: (value) => value || "-",
            },
            {
                title: "Pengusul",
                responsive: ["sm"],
                render: (_, record) => record.creator?.name || "-",
            },
            {
                title: "Aksi",
                width: showCheckActions ? 220 : 88,
                align: "center",
                render: (_, record) => {
                    const actions = [];

                    if (showCheckActions) {
                        if (groupState === "pending") {
                            actions.push(
                                <Button
                                    key="bought"
                                    size="small"
                                    type="primary"
                                    onClick={() => patchState(record, "bought")}
                                >
                                    Dibeli
                                </Button>,
                                <Button
                                    key="unavailable"
                                    size="small"
                                    onClick={() =>
                                        patchState(record, "unavailable")
                                    }
                                >
                                    Tidak ada
                                </Button>,
                            );
                        } else {
                            actions.push(
                                <Button
                                    key="pending"
                                    size="small"
                                    onClick={() => patchState(record, "pending")}
                                >
                                    Batalkan
                                </Button>,
                            );
                        }
                    }

                    if (
                        record.can_delete &&
                        can.create &&
                        !isClosed
                    ) {
                        actions.push(
                            <Button
                                key="delete"
                                danger
                                size="small"
                                icon={<DeleteOutlined />}
                                onClick={() => handleDelete(record)}
                            >
                                Hapus
                            </Button>,
                        );
                    }

                    if (actions.length === 0) {
                        return null;
                    }

                    return <Space size="small" wrap>{actions}</Space>;
                },
            },
        ];
    };

    const statusTag =
        list.status === "closed" ? (
            <Tag color="default">Selesai</Tag>
        ) : (
            <Tag color="green">Buka</Tag>
        );

    const toolbar = (
        <Space wrap>
            {can.create && !isClosed ? (
                <>
                    <Button
                        type="primary"
                        icon={<PlusOutlined />}
                        onClick={openModal}
                    >
                        Tambah Barang
                    </Button>
                    <Button onClick={handleLowStock}>
                        Tambah dari Stok Menipis ({lowStockCount})
                    </Button>
                </>
            ) : null}
            {can.close && !isClosed ? (
                <Button danger onClick={handleCloseList}>
                    Tutup Daftar
                </Button>
            ) : null}
        </Space>
    );

    return (
        <>
            <Head>
                <title>Daftar Belanja - VASIA Stationery</title>
            </Head>

            <LayoutAccount>
                <Spin spinning={loading}>
                    <Card
                        title={
                            <Space wrap align="center">
                                <Title level={4} style={{ margin: 0 }}>
                                    DAFTAR BELANJA
                                </Title>
                                <Text type="secondary">
                                    {formatDateOnly(list.list_date)}
                                </Text>
                                {statusTag}
                            </Space>
                        }
                        extra={toolbar}
                    >
                        {flash.success && (
                            <Alert
                                type="success"
                                message={flash.success}
                                showIcon
                                style={{ marginBottom: 16 }}
                            />
                        )}

                        {isClosed && (list.closed_at || list.closed_by) && (
                            <Alert
                                type="warning"
                                showIcon
                                style={{ marginBottom: 16 }}
                                message={`Daftar ditutup ${formatDateTime(list.closed_at)} oleh ${list.closed_by || "-"}.`}
                            />
                        )}

                        <Alert
                            type="info"
                            showIcon
                            style={{ marginBottom: 16 }}
                            message="Daftar ini tidak menambah stok; catat pembelian di menu Pembelian Supplier."
                        />

                        {items.length === 0 ? (
                            <Text type="secondary">
                                Belum ada barang di daftar hari ini.
                            </Text>
                        ) : (
                            GROUPS.map((group) => {
                                const groupItems = itemsByState[group.state];
                                return (
                                    <div key={group.key} style={{ marginBottom: 24 }}>
                                        <Title level={5} style={{ marginBottom: 8 }}>
                                            {group.title} ({groupItems.length})
                                        </Title>
                                        <Table
                                            rowKey="id"
                                            columns={buildColumns(group.state)}
                                            dataSource={groupItems}
                                            pagination={false}
                                            locale={{
                                                emptyText: "Tidak ada barang.",
                                            }}
                                            scroll={{ x: true }}
                                            size="small"
                                        />
                                    </div>
                                );
                            })
                        )}
                    </Card>
                </Spin>

                <Modal
                    title="Tambah Barang ke Daftar"
                    open={modalOpen}
                    onCancel={closeModal}
                    onOk={submitItem}
                    okText="Simpan"
                    cancelText="Batal"
                    confirmLoading={loading}
                    destroyOnClose
                >
                    <Form layout="vertical" style={{ marginTop: 8 }}>
                        <Form.Item
                            label="Cari produk di master"
                            validateStatus={
                                form.errors.product_id ? "error" : undefined
                            }
                            help={form.errors.product_id}
                        >
                            <Input
                                value={productSearch}
                                onChange={(e) => {
                                    const value = e.target.value;
                                    setProductSearch(value);
                                    if (form.data.product_id) {
                                        form.setData("product_id", null);
                                    }
                                }}
                                placeholder="Ketik nama produk..."
                                allowClear
                                onClear={clearProductSelection}
                            />
                        </Form.Item>

                        {filteredProducts.length > 0 && !form.data.product_id && (
                            <List
                                size="small"
                                bordered
                                style={{ marginBottom: 16, maxHeight: 200, overflow: "auto" }}
                                dataSource={filteredProducts}
                                renderItem={(product) => (
                                    <List.Item
                                        style={{ cursor: "pointer" }}
                                        onClick={() => selectProduct(product)}
                                    >
                                        <Text>
                                            {product.title}{" "}
                                            <Text type="secondary">
                                                (stok: {product.stock}{" "}
                                                {product.unit || ""})
                                            </Text>
                                        </Text>
                                    </List.Item>
                                )}
                            />
                        )}

                        {form.data.product_id && (
                            <Alert
                                type="success"
                                showIcon
                                style={{ marginBottom: 16 }}
                                message="Produk master dipilih"
                                action={
                                    <Button size="small" onClick={clearProductSelection}>
                                        Ganti
                                    </Button>
                                }
                            />
                        )}

                        {!form.data.product_id && (
                            <>
                                <Form.Item
                                    label="Nama barang (kalau belum ada di master)"
                                    validateStatus={
                                        form.errors.name ? "error" : undefined
                                    }
                                    help={form.errors.name}
                                >
                                    <Input
                                        value={form.data.name}
                                        onChange={(e) =>
                                            form.setData("name", e.target.value)
                                        }
                                        placeholder="Contoh: Lem Korea 100ml"
                                        maxLength={150}
                                    />
                                </Form.Item>
                                <Form.Item
                                    label="Satuan"
                                    validateStatus={
                                        form.errors.unit ? "error" : undefined
                                    }
                                    help={form.errors.unit}
                                >
                                    <Input
                                        value={form.data.unit}
                                        onChange={(e) =>
                                            form.setData("unit", e.target.value)
                                        }
                                        placeholder="pcs, rim, botol, ..."
                                        maxLength={30}
                                    />
                                </Form.Item>
                            </>
                        )}

                        <Form.Item
                            label="Jumlah"
                            required
                            validateStatus={form.errors.qty ? "error" : undefined}
                            help={form.errors.qty}
                        >
                            <InputNumber
                                min={1}
                                max={9999}
                                value={form.data.qty}
                                onChange={(value) =>
                                    form.setData("qty", value ?? 1)
                                }
                                style={{ width: "100%" }}
                            />
                        </Form.Item>

                        <Form.Item
                            label="Catatan"
                            validateStatus={form.errors.note ? "error" : undefined}
                            help={form.errors.note}
                        >
                            <Input.TextArea
                                value={form.data.note}
                                onChange={(e) =>
                                    form.setData("note", e.target.value)
                                }
                                rows={2}
                                maxLength={255}
                                placeholder="Opsional"
                            />
                        </Form.Item>

                        {form.errors.list && (
                            <Alert type="error" message={form.errors.list} />
                        )}
                    </Form>
                </Modal>
            </LayoutAccount>
        </>
    );
}