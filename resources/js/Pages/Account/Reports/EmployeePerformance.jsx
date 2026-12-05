import LayoutAccount from "../../../Layouts/Account";
import {
    formatRupiah,
    formatRupiahAxis,
    formatRupiahCompact,
} from "../../../Utils/format";
import { Head, router, usePage } from "@inertiajs/react";
import { useMemo, useState } from "react";
import {
    Button,
    Card,
    Col,
    DatePicker,
    Grid,
    List,
    Row,
    Select,
    Space,
    Statistic,
    Table,
    Tag,
    Typography,
} from "antd";
import {
    FilterOutlined,
    ReloadOutlined,
    TrophyOutlined,
} from "@ant-design/icons";
import dayjs from "dayjs";
import {
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from "recharts";

const { Title, Text } = Typography;
const { RangePicker } = DatePicker;

const MODE_OPTIONS = [
    { value: "monthly", label: "Bulanan" },
    { value: "weekly", label: "Mingguan" },
    { value: "range", label: "Rentang Tanggal" },
];

const tealCardStyle = {
    borderColor: "var(--brand-primary)",
    background:
        "linear-gradient(135deg, rgba(13,148,136,0.06) 0%, rgba(16,185,129,0.04) 100%)",
};

const navigateOpts = { preserveState: true, preserveScroll: true };

const formatJamKerja = (menit) => {
    const total = Number(menit) || 0;
    const jam = Math.floor(total / 60);
    const sisa = total % 60;
    return `${jam}j ${sisa}m`;
};

const tanpaAktivitas = (row) =>
    (row.transaksi || 0) === 0 &&
    (row.shift || 0) === 0 &&
    (row.jam_kerja_menit || 0) === 0;

const formatTargetPencapaian = (row) => {
    const hasTarget = row.target !== null && row.target !== undefined;
    const hasPencapaian =
        row.pencapaian_persen !== null && row.pencapaian_persen !== undefined;

    if (!hasTarget && !hasPencapaian) {
        return "—";
    }

    const targetStr = hasTarget ? formatRupiahCompact(row.target) : "—";
    const capStr = hasPencapaian ? `${row.pencapaian_persen}%` : "—";

    return `${targetStr} / ${capStr}`;
};

const renderSelisihKas = (value) => {
    const num = Number(value) || 0;
    const color =
        num === 0 ? "var(--semantic-success)" : "var(--semantic-error)";

    return (
        <Text style={{ color }}>
            {formatRupiah(num)}
        </Text>
    );
};

export default function EmployeePerformanceReport() {
    const {
        filters = {},
        ringkasan = {},
        karyawan = [],
        tren_harian = [],
    } = usePage().props;

    const screens = Grid.useBreakpoint();
    const isMobile = !screens.sm;

    const [mode, setMode] = useState(filters.mode || "monthly");
    const [bulan, setBulan] = useState(
        filters.bulan ? dayjs(`${filters.bulan}-01`) : dayjs(),
    );
    const [tanggal, setTanggal] = useState(
        filters.tanggal ? dayjs(filters.tanggal) : dayjs(),
    );
    const [dateRange, setDateRange] = useState([
        dayjs(filters.start_date),
        dayjs(filters.end_date),
    ]);

    const buildParams = (overrides = {}) => {
        const currentMode = overrides.mode ?? mode;

        if (currentMode === "monthly") {
            const b = overrides.bulan ?? bulan;
            return {
                mode: "monthly",
                bulan: dayjs(b).format("YYYY-MM"),
            };
        }

        if (currentMode === "weekly") {
            const t = overrides.tanggal ?? tanggal;
            return {
                mode: "weekly",
                tanggal: dayjs(t).format("YYYY-MM-DD"),
            };
        }

        const range = overrides.dateRange ?? dateRange;
        return {
            mode: "range",
            start_date: range?.[0]?.format("YYYY-MM-DD"),
            end_date: range?.[1]?.format("YYYY-MM-DD"),
        };
    };

    const handleFilter = (e) => {
        e.preventDefault();
        router.get(
            "/account/reports/employee-performance",
            buildParams(),
            navigateOpts,
        );
    };

    const handleReset = () => {
        const now = dayjs();
        setMode("monthly");
        setBulan(now);
        setTanggal(now);
        const range = [now.startOf("month"), now.endOf("month")];
        setDateRange(range);
        router.get(
            "/account/reports/employee-performance",
            { mode: "monthly", bulan: now.format("YYYY-MM") },
            navigateOpts,
        );
    };

    const leaderboard = useMemo(
        () => (karyawan || []).slice(0, 3),
        [karyawan],
    );

    const chartData = useMemo(
        () =>
            (tren_harian || []).map((row) => ({
                ...row,
                label: dayjs(row.tanggal).format("DD/MM/YYYY"),
            })),
        [tren_harian],
    );

    const rowMutedStyle = (row) =>
        tanpaAktivitas(row) ? { opacity: 0.55 } : undefined;

    const columns = [
        {
            title: "#",
            dataIndex: "peringkat",
            width: 52,
            align: "center",
        },
        {
            title: "Nama",
            dataIndex: "name",
            width: 160,
            render: (name, row) => (
                <div>
                    <Text
                        strong={!tanpaAktivitas(row)}
                        type={tanpaAktivitas(row) ? "secondary" : undefined}
                    >
                        {name}
                    </Text>
                    {row.role ? (
                        <div>
                            <Text type="secondary" style={{ fontSize: 12 }}>
                                {row.role}
                            </Text>
                        </div>
                    ) : null}
                </div>
            ),
        },
        {
            title: "Shift",
            dataIndex: "shift",
            align: "center",
            width: 72,
        },
        {
            title: "Jam Kerja",
            dataIndex: "jam_kerja_menit",
            width: 120,
            render: (menit, row) => (
                <Space size={4} wrap>
                    <Text type={tanpaAktivitas(row) ? "secondary" : undefined}>
                        {formatJamKerja(menit)}
                    </Text>
                    {row.ada_shift_berjalan ? (
                        <Tag color="processing" style={{ margin: 0 }}>
                            berjalan
                        </Tag>
                    ) : null}
                </Space>
            ),
        },
        {
            title: "Trx",
            dataIndex: "transaksi",
            align: "center",
            width: 64,
        },
        {
            title: "Rata-rata",
            dataIndex: "rata_rata",
            align: "right",
            width: 110,
            render: (v) => formatRupiahCompact(v),
        },
        {
            title: "Omzet Toko",
            dataIndex: "omzet_toko",
            align: "right",
            width: 120,
            render: (v) => (
                <Text style={{ color: "var(--brand-primary)" }}>
                    {formatRupiahCompact(v)}
                </Text>
            ),
        },
        {
            title: "Omzet PPOB",
            dataIndex: "omzet_ppob",
            align: "right",
            width: 120,
            render: (v) => formatRupiahCompact(v),
        },
        {
            title: "Total",
            dataIndex: "omzet_total",
            align: "right",
            width: 120,
            render: (v) => (
                <Text strong style={{ color: "var(--brand-primary)" }}>
                    {formatRupiahCompact(v)}
                </Text>
            ),
        },
        {
            title: "Laba",
            dataIndex: "laba",
            align: "right",
            width: 110,
            render: (v) => (
                <Text style={{ color: "var(--semantic-success)" }}>
                    {formatRupiahCompact(v)}
                </Text>
            ),
        },
        {
            title: "Selisih Kas",
            dataIndex: "selisih_kas",
            align: "right",
            width: 120,
            render: renderSelisihKas,
        },
        {
            title: "Target / Pencapaian",
            key: "target",
            width: 160,
            render: (_, row) => (
                <Text type="secondary">{formatTargetPencapaian(row)}</Text>
            ),
        },
    ];

    const renderMobileCard = (row) => (
        <List.Item key={row.user_id}>
            <Card
                size="small"
                style={{
                    width: "100%",
                    ...rowMutedStyle(row),
                }}
            >
                <Space align="start" style={{ width: "100%", justifyContent: "space-between" }}>
                    <div>
                        <Text type="secondary">#{row.peringkat}</Text>
                        <div>
                            <Text strong={!tanpaAktivitas(row)} type={tanpaAktivitas(row) ? "secondary" : undefined}>
                                {row.name}
                            </Text>
                        </div>
                        {row.role ? (
                            <Text type="secondary" style={{ fontSize: 12 }}>
                                {row.role}
                            </Text>
                        ) : null}
                    </div>
                    <Text strong style={{ color: "var(--brand-primary)" }}>
                        {formatRupiahCompact(row.omzet_total)}
                    </Text>
                </Space>
                <Row gutter={[8, 8]} style={{ marginTop: 12 }}>
                    <Col span={12}>
                        <Text type="secondary">Shift</Text>
                        <div>{row.shift}</div>
                    </Col>
                    <Col span={12}>
                        <Text type="secondary">Jam kerja</Text>
                        <div>
                            <Space size={4}>
                                <span>{formatJamKerja(row.jam_kerja_menit)}</span>
                                {row.ada_shift_berjalan ? (
                                    <Tag color="processing" style={{ margin: 0 }}>
                                        berjalan
                                    </Tag>
                                ) : null}
                            </Space>
                        </div>
                    </Col>
                    <Col span={12}>
                        <Text type="secondary">Trx</Text>
                        <div>{row.transaksi}</div>
                    </Col>
                    <Col span={12}>
                        <Text type="secondary">Rata-rata</Text>
                        <div>{formatRupiahCompact(row.rata_rata)}</div>
                    </Col>
                    <Col span={12}>
                        <Text type="secondary">Toko</Text>
                        <div>{formatRupiahCompact(row.omzet_toko)}</div>
                    </Col>
                    <Col span={12}>
                        <Text type="secondary">PPOB</Text>
                        <div>{formatRupiahCompact(row.omzet_ppob)}</div>
                    </Col>
                    <Col span={12}>
                        <Text type="secondary">Laba</Text>
                        <div>{formatRupiahCompact(row.laba)}</div>
                    </Col>
                    <Col span={12}>
                        <Text type="secondary">Selisih kas</Text>
                        <div>{renderSelisihKas(row.selisih_kas)}</div>
                    </Col>
                    <Col span={24}>
                        <Text type="secondary">Target / pencapaian</Text>
                        <div>{formatTargetPencapaian(row)}</div>
                    </Col>
                </Row>
            </Card>
        </List.Item>
    );

    return (
        <>
            <Head title="Kinerja Karyawan" />

            <LayoutAccount>
                <Card
                    title={
                        <div>
                            <Title level={4} style={{ margin: 0 }}>
                                <TrophyOutlined style={{ marginRight: 8 }} />
                                KINERJA KARYAWAN
                            </Title>
                            {filters.label_periode ? (
                                <Text type="secondary" style={{ fontSize: 13 }}>
                                    {filters.label_periode}
                                </Text>
                            ) : null}
                        </div>
                    }
                >
                    <form onSubmit={handleFilter}>
                        <Row gutter={[12, 12]} style={{ marginBottom: 16 }}>
                            <Col xs={24} sm={8} lg={4}>
                                <Select
                                    style={{ width: "100%" }}
                                    value={mode}
                                    onChange={setMode}
                                    options={MODE_OPTIONS}
                                />
                            </Col>
                            {mode === "monthly" && (
                                <Col xs={24} sm={8} lg={5}>
                                    <DatePicker
                                        picker="month"
                                        style={{ width: "100%" }}
                                        allowClear={false}
                                        format="MMMM YYYY"
                                        value={bulan}
                                        onChange={(v) => setBulan(v)}
                                    />
                                </Col>
                            )}
                            {mode === "weekly" && (
                                <Col xs={24} sm={8} lg={5}>
                                    <DatePicker
                                        style={{ width: "100%" }}
                                        allowClear={false}
                                        format="DD/MM/YYYY"
                                        value={tanggal}
                                        onChange={(v) => setTanggal(v)}
                                    />
                                </Col>
                            )}
                            {mode === "range" && (
                                <Col xs={24} sm={16} lg={8}>
                                    <RangePicker
                                        style={{ width: "100%" }}
                                        allowClear={false}
                                        format="DD/MM/YYYY"
                                        value={dateRange}
                                        onChange={(v) => setDateRange(v || [])}
                                    />
                                </Col>
                            )}
                            <Col xs={24} sm={24} lg={mode === "range" ? 7 : 15}>
                                <Space wrap>
                                    <Button
                                        type="primary"
                                        htmlType="submit"
                                        icon={<FilterOutlined />}
                                    >
                                        Terapkan
                                    </Button>
                                    <Button
                                        icon={<ReloadOutlined />}
                                        onClick={handleReset}
                                    >
                                        Reset
                                    </Button>
                                </Space>
                            </Col>
                        </Row>
                    </form>

                    <Row gutter={[16, 16]} style={{ marginBottom: 24 }}>
                        <Col xs={12} sm={8} md={4}>
                            <Card size="small" style={tealCardStyle}>
                                <Statistic
                                    title="Omzet Total"
                                    value={formatRupiahCompact(
                                        ringkasan.omzet_total || 0,
                                    )}
                                    valueStyle={{
                                        color: "var(--brand-primary)",
                                        fontSize: isMobile ? 16 : 20,
                                    }}
                                />
                            </Card>
                        </Col>
                        <Col xs={12} sm={8} md={4}>
                            <Card size="small" style={tealCardStyle}>
                                <Statistic
                                    title="Omzet Toko"
                                    value={formatRupiahCompact(
                                        ringkasan.omzet_toko || 0,
                                    )}
                                    valueStyle={{
                                        color: "var(--brand-primary)",
                                        fontSize: isMobile ? 16 : 20,
                                    }}
                                />
                            </Card>
                        </Col>
                        <Col xs={12} sm={8} md={4}>
                            <Card size="small">
                                <Statistic
                                    title="Omzet PPOB"
                                    value={formatRupiahCompact(
                                        ringkasan.omzet_ppob || 0,
                                    )}
                                    valueStyle={{ fontSize: isMobile ? 16 : 20 }}
                                />
                            </Card>
                        </Col>
                        <Col xs={12} sm={8} md={4}>
                            <Card size="small">
                                <Statistic
                                    title="Laba Kotor"
                                    value={formatRupiahCompact(ringkasan.laba || 0)}
                                    valueStyle={{
                                        color: "var(--semantic-success)",
                                        fontSize: isMobile ? 16 : 20,
                                    }}
                                />
                            </Card>
                        </Col>
                        <Col xs={12} sm={8} md={4}>
                            <Card size="small">
                                <Statistic
                                    title="Transaksi"
                                    value={ringkasan.transaksi || 0}
                                />
                            </Card>
                        </Col>
                        <Col xs={12} sm={8} md={4}>
                            <Card size="small">
                                <Statistic
                                    title="Jam Kerja"
                                    value={formatJamKerja(
                                        ringkasan.jam_kerja_menit || 0,
                                    )}
                                    valueStyle={{ fontSize: isMobile ? 16 : 18 }}
                                />
                            </Card>
                        </Col>
                    </Row>

                    {leaderboard.length > 0 ? (
                        <>
                            <Title level={5} style={{ marginBottom: 12 }}>
                                Peringkat teratas
                            </Title>
                            <Row gutter={[16, 16]} style={{ marginBottom: 24 }}>
                                {leaderboard.map((row) => (
                                    <Col xs={24} sm={8} key={row.user_id}>
                                        <Card size="small" style={tealCardStyle}>
                                            <Text type="secondary">
                                                #{row.peringkat}
                                            </Text>
                                            <div>
                                                <Text
                                                    strong
                                                    style={{
                                                        color: "var(--brand-primary)",
                                                    }}
                                                >
                                                    {row.name}
                                                </Text>
                                            </div>
                                            <div style={{ marginTop: 8 }}>
                                                <Text type="secondary">
                                                    Omzet total
                                                </Text>
                                                <div>
                                                    <Text strong>
                                                        {formatRupiahCompact(
                                                            row.omzet_total,
                                                        )}
                                                    </Text>
                                                </div>
                                            </div>
                                            <div>
                                                <Text type="secondary">
                                                    Pencapaian{" "}
                                                </Text>
                                                <Text>
                                                    {row.pencapaian_persen !==
                                                        null &&
                                                    row.pencapaian_persen !==
                                                        undefined
                                                        ? `${row.pencapaian_persen}%`
                                                        : "—"}
                                                </Text>
                                            </div>
                                        </Card>
                                    </Col>
                                ))}
                            </Row>
                        </>
                    ) : null}

                    <Title level={5} style={{ marginBottom: 12 }}>
                        Daftar karyawan
                    </Title>

                    {isMobile ? (
                        <List
                            dataSource={karyawan}
                            locale={{
                                emptyText:
                                    "Tidak ada data karyawan untuk periode ini.",
                            }}
                            renderItem={renderMobileCard}
                        />
                    ) : (
                        <Card styles={{ body: { overflowX: "hidden" } }}>
                            <Table
                                rowKey="user_id"
                                size="small"
                                columns={columns}
                                dataSource={karyawan}
                                pagination={false}
                                scroll={{ x: "max-content" }}
                                onRow={(row) => ({
                                    style: rowMutedStyle(row),
                                })}
                                locale={{
                                    emptyText:
                                        "Tidak ada data karyawan untuk periode ini.",
                                }}
                            />
                        </Card>
                    )}

                    {chartData.length > 0 ? (
                        <Card
                            size="small"
                            title="Tren harian omzet"
                            style={{ marginTop: 28 }}
                        >
                            <ResponsiveContainer width="100%" height={300}>
                                <BarChart data={chartData}>
                                    <CartesianGrid strokeDasharray="3 3" />
                                    <XAxis
                                        dataKey="label"
                                        tick={{ fontSize: 11 }}
                                    />
                                    <YAxis tickFormatter={formatRupiahAxis} />
                                    <Tooltip
                                        formatter={(value, name) => [
                                            formatRupiah(value),
                                            name,
                                        ]}
                                    />
                                    <Legend />
                                    <Bar
                                        dataKey="omzet_toko"
                                        name="Omzet Toko"
                                        stackId="omzet"
                                        fill={"var(--brand-primary)"}
                                        radius={[0, 0, 0, 0]}
                                    />
                                    <Bar
                                        dataKey="omzet_ppob"
                                        name="Omzet PPOB"
                                        stackId="omzet"
                                        fill={"var(--semantic-success)"}
                                        radius={[4, 4, 0, 0]}
                                    />
                                </BarChart>
                            </ResponsiveContainer>
                        </Card>
                    ) : null}
                </Card>
            </LayoutAccount>
        </>
    );
}