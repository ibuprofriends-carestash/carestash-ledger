
import { ethers } from "ethers";
import { randomUUID } from "node:crypto";

const CONTRACT_ADDRESS =
    "0x5FbDB2315678afecb367f032d93F642f64180aa3";

const RPC_URL = "http://127.0.0.1:8545";

const ABI = [
    "function owner() view returns (address)",

    "function registerDocument(bytes32 documentHash, uint256 expiresAt)",

    "function verifyDocument(bytes32 documentHash) view returns (bool exists, uint8 status, address registeredBy, uint256 registeredAt, uint256 expiresAt, uint256 revokedAt)",

    "function revokeDocument(bytes32 documentHash)",

    "function totalDocuments() view returns (uint256)"
];

const statuses = [
    "Not Found",
    "Valid",
    "Expired",
    "Revoked"
];

async function main() {

    // Connect to local Ethereum blockchain.

    const provider = new ethers.JsonRpcProvider(RPC_URL);

    try {

        const network = await provider.getNetwork();

        if (network.chainId !== 31337n) {
            throw new Error("Expected local Hardhat network.");
        }

        console.log("\nConnected to Ethereum");
        console.log("Chain ID:", network.chainId.toString());

        const code = await provider.getCode(CONTRACT_ADDRESS);

        if (code === "0x") {
            throw new Error("Contract is not deployed at this address.");
        }

        const signer = await provider.getSigner(0);

        const registry = new ethers.Contract(
            CONTRACT_ADDRESS,
            ABI,
            signer
        );

        console.log("Contract:", CONTRACT_ADDRESS);
        console.log("Owner:", await registry.owner());

        // Generate a fictional test document hash.

        const document = `
            CareStash Test Medical Certificate
            For development testing only.
            Reference: ${randomUUID()}
        `;

        const documentHash = ethers.sha256(
            ethers.toUtf8Bytes(document)
        );

        console.log("\nDOCUMENT HASH:");
        console.log(documentHash);

        // TEST 1: Register document.

        console.log("\n--- REGISTER DOCUMENT ---");

        const registerTx = await registry.registerDocument(
            documentHash,
            0
        );

        const registerReceipt = await registerTx.wait();

        console.log("Registration successful!");
        console.log("Transaction hash:", registerTx.hash);
        console.log("Block number:", registerReceipt.blockNumber);

        // TEST 2: Verify document.

        console.log("\n--- VERIFY DOCUMENT ---");

        const result = await registry.verifyDocument(documentHash);

        console.log("Exists:", result.exists);
        console.log("Status:", statuses[Number(result.status)]);
        console.log("Registered by:", result.registeredBy);

        console.log(
            "Registered at:",
            new Date(
                Number(result.registeredAt) * 1000
            ).toLocaleString()
        );

        if (!result.exists || Number(result.status) !== 1) {
            throw new Error("Registration verification failed.");
        }

        // TEST 3: Verify modified document.

        console.log("\n--- VERIFY MODIFIED DOCUMENT ---");

        const modifiedHash = ethers.sha256(
            ethers.toUtf8Bytes(document + "Modified")
        );

        const modifiedResult =
            await registry.verifyDocument(modifiedHash);

        console.log(
            "Status:",
            statuses[Number(modifiedResult.status)]
        );

        if (modifiedResult.exists) {
            throw new Error("Modified document test failed.");
        }

        // TEST 4: Revoke document.

        console.log("\n--- REVOKE DOCUMENT ---");

        const revokeTx = await registry.revokeDocument(
            documentHash
        );

        const revokeReceipt = await revokeTx.wait();

        console.log("Revocation successful!");
        console.log("Transaction hash:", revokeTx.hash);
        console.log("Block number:", revokeReceipt.blockNumber);

        // TEST 5: Verify revoked document.

        const revokedResult =
            await registry.verifyDocument(documentHash);

        console.log(
            "Final status:",
            statuses[Number(revokedResult.status)]
        );

        if (Number(revokedResult.status) !== 3) {
            throw new Error("Revocation verification failed.");
        }

        console.log(
            "\nTotal registered documents:",
            (await registry.totalDocuments()).toString()
        );

        console.log("\nALL SMOKE TESTS PASSED!");

    } finally {
        provider.destroy();
    }
}

main().catch((error) => {

    console.error("\nBlockchain test failed:");
    console.error(error.message);

    process.exitCode = 1;

});
