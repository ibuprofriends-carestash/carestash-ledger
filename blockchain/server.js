
import express from "express";
import { ethers } from "ethers";
import { timingSafeEqual } from "node:crypto";

const app = express();

const HOST = "127.0.0.1";
const PORT = Number(process.env.CARESTASH_BLOCKCHAIN_PORT || 3001);

const RPC_URL = "http://127.0.0.1:8545";

const CONTRACT_ADDRESS =
    "0x5FbDB2315678afecb367f032d93F642f64180aa3";

const API_TOKEN = process.env.BLOCKCHAIN_API_TOKEN;

if (!API_TOKEN || API_TOKEN.length < 32) {
    console.error("Missing or insufficient API token.");
    process.exit(1);
}

app.disable("x-powered-by");
app.use(express.json({ limit: "8kb" }));

// ========================================
// SMART CONTRACT ABI
// ========================================

const ABI = [
    "event DocumentRegistered(bytes32 indexed documentHash, address indexed registeredBy, uint256 registeredAt, uint256 expiresAt)",

    "function owner() view returns (address)",

    "function authorizedAdmins(address) view returns (bool)",

    "function totalDocuments() view returns (uint256)",

    "function registerDocument(bytes32 documentHash, uint256 expiresAt)",

    "function verifyDocument(bytes32 documentHash) view returns (bool exists, uint8 status, address registeredBy, uint256 registeredAt, uint256 expiresAt, uint256 revokedAt)",

    "function revokeDocument(bytes32 documentHash)"

];

const statuses = [
    "Not Found",
    "Valid",
    "Expired",
    "Revoked"
];

// ========================================
// BLOCKCHAIN CONNECTION
// ========================================

const provider = new ethers.JsonRpcProvider(RPC_URL);

let registry;
let signer;

// ========================================
// API AUTHENTICATION
// ========================================

app.use((req, res, next) => {

    const provided = Buffer.from(
        req.get("Authorization") || ""
    );

    const expected = Buffer.from(
        `Bearer ${API_TOKEN}`
    );

    if (
        provided.length !== expected.length ||
        !timingSafeEqual(provided, expected)
    ) {

        return res.status(401).json({
            success: false,
            message: "Unauthorized API request."
        });

    }

    next();

});

// ========================================
// HELPER FUNCTIONS
// ========================================

function normalizeHash(hash) {

    if (typeof hash !== "string") {
        throw new Error("Document hash is required.");
    }

    const normalized = hash.trim().replace(/^0x/i, "");

    if (!/^[a-fA-F0-9]{64}$/.test(normalized)) {
        throw new Error("Invalid SHA-256 document hash.");
    }

    if (/^0{64}$/.test(normalized)) {
        throw new Error("Invalid zero document hash.");
    }

    return "0x" + normalized.toLowerCase();

}

function formatTimestamp(timestamp) {

    const value = Number(timestamp);

    return value === 0
        ? null
        : new Date(value * 1000).toISOString();

}

async function ensureConnection() {

    const network = await provider.getNetwork();

    if (network.chainId !== 31337n) {
        throw new Error("Unexpected blockchain network.");
    }

    const code = await provider.getCode(
        CONTRACT_ADDRESS
    );

    if (code === "0x") {
        throw new Error("Smart contract not deployed.");
    }

}

function handleError(res, error) {

    console.error(error.shortMessage || error.message);

    return res.status(500).json({
        success: false,
        message: "Blockchain operation failed."
    });

}

// ========================================
// CHECK BLOCKCHAIN CONNECTION
// ========================================

app.get("/health", async (req, res) => {

    try {

        await ensureConnection();

        const network = await provider.getNetwork();

        const blockNumber =
            await provider.getBlockNumber();

        const totalDocuments =
            await registry.totalDocuments();

        res.json({

            success: true,

            connected: true,

            network: "Local Ethereum Development",

            chainId: network.chainId.toString(),

            contractAddress: CONTRACT_ADDRESS,

            blockNumber,

            totalDocuments: totalDocuments.toString()

        });

    } catch (error) {

        handleError(res, error);

    }

});

// ========================================
// REGISTER DOCUMENT
// ========================================

app.post("/register", async (req, res) => {

    let documentHash;
    let expiresAt;

    try {

        documentHash = normalizeHash(
            req.body.documentHash
        );

        expiresAt = req.body.expiresAt ?? 0;

        if (
            !Number.isSafeInteger(expiresAt) ||
            expiresAt < 0
        ) {

            throw new Error("Invalid expiration timestamp.");

        }

        if (
            expiresAt !== 0 &&
            expiresAt <= Math.floor(Date.now() / 1000)
        ) {

            throw new Error("Expiration must be in the future.");

        }

    } catch (error) {

        return res.status(400).json({
            success: false,
            message: error.message
        });

    }

    try {

        await ensureConnection();

        const existing = await registry.verifyDocument(
            documentHash
        );

        if (existing.exists) {

            return res.status(409).json({

                success: false,

                message: "Document already registered."

            });

        }

        const tx = await registry.registerDocument(
            documentHash,
            expiresAt
        );

        const receipt = await tx.wait();

        if (receipt.status !== 1) {
            throw new Error("Transaction failed.");
        }

        const result = await registry.verifyDocument(
            documentHash
        );

        res.json({

            success: true,

            message: "Document registered on blockchain.",
            chainId: (await provider.getNetwork()).chainId.toString(),

            documentHash,

            transactionHash: tx.hash,

            blockNumber: receipt.blockNumber,

            contractAddress: CONTRACT_ADDRESS,

            status: statuses[Number(result.status)],

            registeredBy: result.registeredBy,

            registeredAt: formatTimestamp(
                result.registeredAt
            )

        });

    } catch (error) {

        handleError(res, error);

    }

});

// ========================================
// VERIFY DOCUMENT
// ========================================

app.post("/verify", async (req, res) => {

    let documentHash;

    try {

        documentHash = normalizeHash(
            req.body.documentHash
        );

    } catch (error) {

        return res.status(400).json({
            success: false,
            message: error.message
        });

    }

    try {

        await ensureConnection();

        const result = await registry.verifyDocument(
            documentHash
        );

        let registration = {};
        if (result.exists && req.body.includeRegistration === true) {
            // Recover the original receipt after a retry or for another copy of the same file.
            const [event] = await registry.queryFilter(registry.filters.DocumentRegistered(documentHash));
            if (!event) throw new Error("Registration receipt unavailable.");
            registration = {
                transactionHash: event.transactionHash,
                blockNumber: event.blockNumber,
                chainId: (await provider.getNetwork()).chainId.toString()
            };
        }

        res.json({

            success: true,

            ...registration,
            exists: result.exists,

            documentHash,

            status: statuses[Number(result.status)],

            registeredBy: result.exists
                ? result.registeredBy
                : null,

            registeredAt: formatTimestamp(
                result.registeredAt
            ),

            expiresAt: formatTimestamp(
                result.expiresAt
            ),

            revokedAt: formatTimestamp(
                result.revokedAt
            ),

            contractAddress: CONTRACT_ADDRESS

        });

    } catch (error) {

        handleError(res, error);

    }

});

// ========================================
// REVOKE DOCUMENT
// ========================================

app.post("/revoke", async (req, res) => {

    let documentHash;

    try {

        documentHash = normalizeHash(
            req.body.documentHash
        );

    } catch (error) {

        return res.status(400).json({
            success: false,
            message: error.message
        });

    }

    try {

        await ensureConnection();

        const existing = await registry.verifyDocument(
            documentHash
        );

        if (!existing.exists) {

            return res.status(404).json({

                success: false,

                message: "Document not found."

            });

        }

        if (Number(existing.status) === 3) {

            return res.status(409).json({

                success: false,

                message: "Document already revoked."

            });

        }

        const tx = await registry.revokeDocument(
            documentHash
        );

        const receipt = await tx.wait();

        if (receipt.status !== 1) {
            throw new Error("Transaction failed.");
        }

        const result = await registry.verifyDocument(
            documentHash
        );

        res.json({

            success: true,

            message: "Document revoked on blockchain.",

            documentHash,

            transactionHash: tx.hash,

            blockNumber: receipt.blockNumber,

            status: statuses[Number(result.status)],

            revokedAt: formatTimestamp(
                result.revokedAt
            )

        });

    } catch (error) {

        handleError(res, error);

    }

});

// ========================================
// START API SERVER
// ========================================

async function startServer() {

    await ensureConnection();

    signer = await provider.getSigner(0);

    registry = new ethers.Contract(
        CONTRACT_ADDRESS,
        ABI,
        signer
    );

    const signerAddress = await signer.getAddress();

    if (!(await registry.authorizedAdmins(signerAddress))) {
        throw new Error("Blockchain signer is not authorized.");
    }

    app.listen(PORT, HOST, () => {

        console.log("");
        console.log("======================================");
        console.log(" CARESTASH BLOCKCHAIN API");
        console.log("======================================");
        console.log("Status: Running");
        console.log(`API: http://${HOST}:${PORT}`);
        console.log("Ethereum RPC: " + RPC_URL);
        console.log("Contract: " + CONTRACT_ADDRESS);
        console.log("Authentication: Enabled");
        console.log("======================================");
        console.log("");

    });

}

startServer().catch((error) => {

    console.error("Unable to start blockchain API:");
    console.error(error.message);

    provider.destroy();

    process.exit(1);

});
