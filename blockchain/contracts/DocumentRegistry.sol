
// SPDX-License-Identifier: MIT
pragma solidity ^0.8.24;

contract DocumentRegistry {

    // =====================================
    // CONTRACT OWNER AND AUTHORIZED USERS
    // =====================================

    address public owner;

    mapping(address => bool) public authorizedAdmins;

    // =====================================
    // DOCUMENT STRUCTURE
    // =====================================

    struct Document {
        bytes32 documentHash;
        address registeredBy;
        uint256 registeredAt;
        uint256 expiresAt;
        bool exists;
        bool revoked;
        uint256 revokedAt;
    }

    enum DocumentStatus {
        NotFound,
        Valid,
        Expired,
        Revoked
    }

    mapping(bytes32 => Document) private documents;

    uint256 public totalDocuments;

    // =====================================
    // BLOCKCHAIN EVENTS
    // =====================================

    event DocumentRegistered(
        bytes32 indexed documentHash,
        address indexed registeredBy,
        uint256 registeredAt,
        uint256 expiresAt
    );

    event DocumentRevoked(
        bytes32 indexed documentHash,
        address indexed revokedBy,
        uint256 revokedAt
    );

    event AdminAuthorized(
        address indexed admin
    );

    event AdminRemoved(
        address indexed admin
    );

    // =====================================
    // CONSTRUCTOR
    // =====================================

    constructor() {
        owner = msg.sender;
        authorizedAdmins[msg.sender] = true;
    }

    // =====================================
    // ACCESS CONTROL
    // =====================================

    modifier onlyOwner() {
        require(
            msg.sender == owner,
            "Only contract owner allowed"
        );
        _;
    }

    modifier onlyAdmin() {
        require(
            authorizedAdmins[msg.sender],
            "Unauthorized administrator"
        );
        _;
    }

    // =====================================
    // AUTHORIZE ADMINISTRATOR
    // =====================================

    function authorizeAdmin(
        address admin
    ) external onlyOwner {

        require(
            admin != address(0),
            "Invalid administrator address"
        );

        authorizedAdmins[admin] = true;

        emit AdminAuthorized(admin);
    }

    // =====================================
    // REMOVE ADMINISTRATOR
    // =====================================

    function removeAdmin(
        address admin
    ) external onlyOwner {

        require(
            admin != owner,
            "Cannot remove contract owner"
        );

        authorizedAdmins[admin] = false;

        emit AdminRemoved(admin);
    }

    // =====================================
    // REGISTER DOCUMENT
    // =====================================

    function registerDocument(
        bytes32 documentHash,
        uint256 expiresAt
    ) external onlyAdmin {

        require(
            documentHash != bytes32(0),
            "Invalid document hash"
        );

        require(
            !documents[documentHash].exists,
            "Document already registered"
        );

        require(
            expiresAt == 0 ||
            expiresAt > block.timestamp,
            "Expiration must be in the future"
        );

        documents[documentHash] = Document({
            documentHash: documentHash,
            registeredBy: msg.sender,
            registeredAt: block.timestamp,
            expiresAt: expiresAt,
            exists: true,
            revoked: false,
            revokedAt: 0
        });

        totalDocuments++;

        emit DocumentRegistered(
            documentHash,
            msg.sender,
            block.timestamp,
            expiresAt
        );
    }

    // =====================================
    // GET DOCUMENT STATUS
    // =====================================

    function getDocumentStatus(
        bytes32 documentHash
    ) public view returns (DocumentStatus) {

        Document storage doc =
            documents[documentHash];

        if (!doc.exists) {
            return DocumentStatus.NotFound;
        }

        if (doc.revoked) {
            return DocumentStatus.Revoked;
        }

        if (
            doc.expiresAt != 0 &&
            block.timestamp >= doc.expiresAt
        ) {
            return DocumentStatus.Expired;
        }

        return DocumentStatus.Valid;
    }

    // =====================================
    // VERIFY DOCUMENT
    // =====================================

    function verifyDocument(
        bytes32 documentHash
    ) external view returns (
        bool exists,
        DocumentStatus status,
        address registeredBy,
        uint256 registeredAt,
        uint256 expiresAt,
        uint256 revokedAt
    ) {

        Document storage doc =
            documents[documentHash];

        return (
            doc.exists,
            getDocumentStatus(documentHash),
            doc.registeredBy,
            doc.registeredAt,
            doc.expiresAt,
            doc.revokedAt
        );
    }

    // =====================================
    // REVOKE DOCUMENT
    // =====================================

    function revokeDocument(
        bytes32 documentHash
    ) external onlyAdmin {

        Document storage doc =
            documents[documentHash];

        require(
            doc.exists,
            "Document not found"
        );

        require(
            !doc.revoked,
            "Document already revoked"
        );

        doc.revoked = true;
        doc.revokedAt = block.timestamp;

        emit DocumentRevoked(
            documentHash,
            msg.sender,
            block.timestamp
        );
    }

    // =====================================
    // CHECK DOCUMENT REGISTRATION
    // =====================================

    function isRegistered(
        bytes32 documentHash
    ) external view returns (bool) {

        return documents[documentHash].exists;
    }

}
